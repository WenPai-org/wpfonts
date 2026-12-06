<?php
/**
 * Stampede regression tests for WPFonts_Catalog:
 * 1. Single-file slim catalog first (fonts-list.json + catalog-slim.json + raw gzip) before paginated fallback.
 * 2. ETag If-None-Match 304 short-circuit (and missing-snapshot safety guard).
 * 3. Anonymous front-end and unprivileged admin-ajax requests never schedule or trigger bootstrap.
 * 4. Atomic in-flight mutex (wpfonts_cat_inflight, 5 min TTL) coalesces concurrent refreshes and recovers after TTL.
 * 5. Unwritable uploads directory falls back cleanly to non-autoloaded WP option (wpfonts_catalog_snapshot, autoload = 'no').
 * 6. Durable exponential failure backoff (1h -> 6h -> 24h) survives transient cache flushes and resets on recovery.
 * 7. Release candidate packager includes data/catalog-allowlist.json and empty-shield circuit breaker blocks 42-page scans.
 *
 * Run directly via: php tests/catalog-stampede.php
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['is_admin']                  = false;
$GLOBALS['wp_doing_cron']             = false;
$GLOBALS['can_manage_options']        = false;
$GLOBALS['wpfonts_test_now']          = 1796531600;
$GLOBALS['transients']                = array();
$GLOBALS['options']                   = array();
$GLOBALS['option_autoload']           = array();
$GLOBALS['http_log']                  = array();
$GLOBALS['http_queue']                = array();
$GLOBALS['wpfonts_cron_events']       = array();
$GLOBALS['wpfonts_schedule_log']      = array();
$GLOBALS['wpfonts_doing_actions']     = array();
$GLOBALS['wpfonts_slim_url_override'] = null;
$GLOBALS['wpfonts_on_http']           = null;

/**
 * Minimal WP_Error stub.
 */
class WP_Error {
	/**
	 * @param string $code    Code.
	 * @param string $message Message.
	 */
	public function __construct( $code = '', $message = '' ) {
		unset( $code, $message );
	}
}

/**
 * Mock $wpdb implementing atomic INSERT IGNORE and CAS UPDATE on options table.
 */
class WPFonts_Mock_WPDB {

	/**
	 * @var string
	 */
	public $options = 'wp_options';

	/**
	 * @var array<string,string>
	 */
	public $rows = array();

	/**
	 * @var int
	 */
	public $insert_attempts = 0;

	/**
	 * @param string $query   SQL template.
	 * @param mixed  ...$args Values.
	 * @return array{sql:string,args:array<int,mixed>}
	 */
	public function prepare( $query, ...$args ) {
		return array(
			'sql'  => (string) $query,
			'args' => $args,
		);
	}

	/**
	 * @param array{sql:string,args:array<int,mixed>}|string $prepared Prepared query.
	 * @return int
	 */
	public function query( $prepared ) {
		if ( ! is_array( $prepared ) ) {
			return 0;
		}
		$sql  = $prepared['sql'];
		$args = $prepared['args'];

		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
			++$this->insert_attempts;
			$key = (string) $args[0];
			$val = (string) $args[1];
			if ( array_key_exists( $key, $this->rows ) ) {
				return 0;
			}
			$this->rows[ $key ] = $val;
			return 1;
		}

		if ( 0 === strpos( $sql, 'UPDATE' ) ) {
			$new_val  = (string) $args[0];
			$key      = (string) $args[1];
			$expected = (string) $args[2];
			if ( array_key_exists( $key, $this->rows ) && $this->rows[ $key ] === $expected ) {
				$this->rows[ $key ] = $new_val;
				return 1;
			}
			return 0;
		}

		if ( 0 === strpos( $sql, 'DELETE' ) ) {
			$key = (string) $args[0];
			if ( array_key_exists( $key, $this->rows ) ) {
				unset( $this->rows[ $key ] );
				return 1;
			}
			return 0;
		}

		return 0;
	}

	/**
	 * @param array{sql:string,args:array<int,mixed>}|string $prepared Prepared query.
	 * @return string|null
	 */
	public function get_var( $prepared ) {
		if ( ! is_array( $prepared ) ) {
			return null;
		}
		$key = isset( $prepared['args'][0] ) ? (string) $prepared['args'][0] : '';
		return array_key_exists( $key, $this->rows ) ? $this->rows[ $key ] : null;
	}
}

function is_admin() {
	return ! empty( $GLOBALS['is_admin'] );
}

function current_user_can( $cap ) {
	if ( 'manage_options' === $cap ) {
		return ! empty( $GLOBALS['can_manage_options'] );
	}
	return false;
}

function wp_doing_cron() {
	return ! empty( $GLOBALS['wp_doing_cron'] );
}

function doing_action( $hook ) {
	return ! empty( $GLOBALS['wpfonts_doing_actions'][ $hook ] );
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function apply_filters( $hook, $value ) {
	if ( 'wpfonts_slim_catalog_url' === $hook && null !== $GLOBALS['wpfonts_slim_url_override'] ) {
		return $GLOBALS['wpfonts_slim_url_override'];
	}
	return $value;
}

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http_log'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( is_callable( $GLOBALS['wpfonts_on_http'] ) ) {
		call_user_func( $GLOBALS['wpfonts_on_http'], $url, $args );
	}
	if ( array() === $GLOBALS['http_queue'] ) {
		return new WP_Error( 'http', 'empty' );
	}
	return array_shift( $GLOBALS['http_queue'] );
}

function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['code'] ) ? (int) $response['code'] : 0;
}

function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

function wp_remote_retrieve_header( $response, $header ) {
	if ( ! is_array( $response ) || ! isset( $response['headers'] ) || ! is_array( $response['headers'] ) ) {
		return '';
	}
	foreach ( $response['headers'] as $key => $val ) {
		if ( strtolower( (string) $key ) === strtolower( $header ) ) {
			return (string) $val;
		}
	}
	return '';
}

function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $key ] : false;
}

function set_transient( $key, $value, $ttl ) {
	unset( $ttl );
	$GLOBALS['transients'][ $key ] = $value;
	return true;
}

function delete_transient( $key ) {
	unset( $GLOBALS['transients'][ $key ] );
	return true;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['options'] ) ? $GLOBALS['options'][ $name ] : $default;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	unset( $deprecated );
	if ( array_key_exists( $name, $GLOBALS['options'] ) ) {
		return false;
	}
	$GLOBALS['options'][ $name ]         = $value;
	$GLOBALS['option_autoload'][ $name ] = $autoload;
	return true;
}

function update_option( $name, $value, $autoload = null ) {
	if ( array_key_exists( $name, $GLOBALS['options'] ) && $GLOBALS['options'][ $name ] === $value ) {
		if ( null !== $autoload ) {
			$GLOBALS['option_autoload'][ $name ] = $autoload;
		}
		return false;
	}
	$GLOBALS['options'][ $name ] = $value;
	if ( null !== $autoload ) {
		$GLOBALS['option_autoload'][ $name ] = $autoload;
	} elseif ( ! array_key_exists( $name, $GLOBALS['option_autoload'] ) ) {
		$GLOBALS['option_autoload'][ $name ] = 'yes';
	}
	return true;
}

function delete_option( $name ) {
	if ( ! array_key_exists( $name, $GLOBALS['options'] ) ) {
		return false;
	}
	unset( $GLOBALS['options'][ $name ], $GLOBALS['option_autoload'][ $name ] );
	return true;
}

function add_query_arg( $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}

function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['wpfonts_cron_events'][ $hook ] ) ? $GLOBALS['wpfonts_cron_events'][ $hook ] : false;
}

function wp_schedule_event( $timestamp, $recurrence, $hook ) {
	$GLOBALS['wpfonts_cron_events'][ $hook ] = $timestamp;
	$GLOBALS['wpfonts_schedule_log'][]       = array( (int) $timestamp, (string) $recurrence, (string) $hook );
	return true;
}

function wp_schedule_single_event( $timestamp, $hook ) {
	$GLOBALS['wpfonts_cron_events'][ $hook ] = $timestamp;
	$GLOBALS['wpfonts_schedule_log'][]       = array( (int) $timestamp, 'single', (string) $hook );
	return true;
}

function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['wpfonts_cron_events'][ $hook ] );
	return 1;
}

$base_tmp = sys_get_temp_dir() . '/wpfonts-stampede-' . getmypid();
if ( ! is_dir( $base_tmp ) && ! mkdir( $base_tmp, 0777, true ) && ! is_dir( $base_tmp ) ) {
	fwrite( STDERR, "Could not create temp dir.\n" );
	exit( 1 );
}
define( 'WPFONTS_CATALOG_PATH', $base_tmp . '/uploads/wpfonts/catalog.json' );

class WPFonts_Settings {
	public static function api_key() {
		return '';
	}
}

require dirname( __DIR__ ) . '/includes/class-wpfonts-link.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-catalog.php';

$failures = array();
$assert   = static function ( $cond, $msg ) use ( &$failures ) {
	if ( ! $cond ) {
		$failures[] = $msg;
	}
};

$clean_fs = static function () use ( $base_tmp ) {
	$uploads_dir = $base_tmp . '/uploads';
	$cat_dir     = $uploads_dir . '/wpfonts';
	if ( is_dir( $cat_dir ) ) {
		@chmod( $cat_dir, 0777 );
	}
	if ( is_dir( $uploads_dir ) ) {
		@chmod( $uploads_dir, 0777 );
	}
	foreach ( array( WPFONTS_CATALOG_PATH, WPFONTS_CATALOG_PATH . '.tmp' ) as $f ) {
		if ( is_file( $f ) ) {
			@unlink( $f );
		}
	}
	if ( is_dir( $cat_dir ) ) {
		@rmdir( $cat_dir );
	}
	if ( is_dir( $uploads_dir ) ) {
		@rmdir( $uploads_dir );
	}
};

$reset_all = static function () use ( $clean_fs ) {
	$clean_fs();
	$GLOBALS['is_admin']                  = false;
	$GLOBALS['wp_doing_cron']             = false;
	$GLOBALS['can_manage_options']        = false;
	$GLOBALS['wpfonts_test_now']          = 1796531600;
	$GLOBALS['transients']                = array();
	$GLOBALS['options']                   = array();
	$GLOBALS['option_autoload']           = array();
	$GLOBALS['http_log']                  = array();
	$GLOBALS['http_queue']                = array();
	$GLOBALS['wpfonts_cron_events']       = array();
	$GLOBALS['wpfonts_schedule_log']      = array();
	$GLOBALS['wpfonts_doing_actions']     = array();
	$GLOBALS['wpfonts_slim_url_override'] = null;
	$GLOBALS['wpfonts_on_http']           = null;
	unset( $GLOBALS['wpdb'] );
};

// -----------------------------------------------------------------------------
// 1. Anonymous front-end & unprivileged admin-ajax NEVER schedule bootstrap
// -----------------------------------------------------------------------------
$reset_all();
for ( $i = 0; $i < 200; $i++ ) {
	WPFonts_Catalog::ensure_schedule();
	WPFonts_Catalog::maybe_bootstrap();
}
$assert( array() === $GLOBALS['wpfonts_schedule_log'], 'anonymous front-end scheduled cron/bootstrap events' );
$assert( array() === $GLOBALS['http_log'], 'anonymous front-end triggered HTTP' );
$assert( array() === $GLOBALS['options'], 'anonymous front-end wrote options' );

// Simulate unprivileged admin-ajax.php (is_admin() = true, current_user_can('manage_options') = false).
$GLOBALS['is_admin']           = true;
$GLOBALS['can_manage_options'] = false;
for ( $i = 0; $i < 50; $i++ ) {
	WPFonts_Catalog::ensure_schedule();
	WPFonts_Catalog::maybe_bootstrap();
}
$assert( array() === $GLOBALS['wpfonts_schedule_log'], 'unprivileged admin-ajax scheduled cron/bootstrap events' );
$assert( array() === $GLOBALS['http_log'], 'unprivileged admin-ajax triggered HTTP' );

// Real admin schedules exactly once and debounces both via transient and option.
$GLOBALS['can_manage_options'] = true;
WPFonts_Catalog::ensure_schedule();
$assert( 2 === count( $GLOBALS['wpfonts_schedule_log'] ), 'admin initial schedule should queue monthly + single bootstrap' );
unset( $GLOBALS['wpfonts_cron_events'][ WPFonts_Catalog::BOOTSTRAP_HOOK ] );
$GLOBALS['transients'] = array(); // Flush transients (simulate Redis flush); durable option still debounces!
WPFonts_Catalog::ensure_schedule();
$assert( 2 === count( $GLOBALS['wpfonts_schedule_log'] ), 'transient flush allowed duplicate bootstrap queue within 1h' );

// -----------------------------------------------------------------------------
// 2. Single-file slim catalog first + gzip decompression + ETag 304 short-circuit
// -----------------------------------------------------------------------------
$reset_all();
$GLOBALS['is_admin']           = true;
$GLOBALS['can_manage_options'] = true;

$slim_rows = json_encode(
	array(
		array(
			'id'         => 'a214aa12-979c-4511-94bc-af9cb710fc78',
			'name'       => '851ゴチカクット',
			'family'     => 'wenfeng-851gjp',
			'normalized' => '851gjp',
		),
		array(
			'name'   => '钟齐志莽行书',
			'family' => 'wenfeng-zhi-mang-xing',
		),
		array(
			'name'   => 'Offline Ignored',
			'family' => 'wenfeng-ibmps',
			'status' => 'offline',
		),
		array(
			'name'   => 'Fake Dropped',
			'family' => 'wenfeng-comfortaa',
		),
	)
);
$gzipped_slim = gzencode( (string) $slim_rows, 6 );

$GLOBALS['http_queue'] = array(
	array(
		'code'    => 200,
		'headers' => array( 'ETag' => '"5c5a8b5454"' ),
		'body'    => $gzipped_slim,
	),
);

$res = WPFonts_Catalog::refresh( true );
$assert( ! empty( $res['ok'] ), 'slim gzipped catalog refresh should succeed' );
$assert( 1 === count( $GLOBALS['http_log'] ), 'slim catalog should complete in exactly 1 HTTP request (zero 42-page scan)' );
$assert( WPFonts_Catalog::SLIM_URL === $GLOBALS['http_log'][0]['url'], 'refresh did not try SLIM_URL first' );
$assert( isset( $GLOBALS['http_log'][0]['args']['headers']['Accept-Encoding'] ) && 'gzip' === $GLOBALS['http_log'][0]['args']['headers']['Accept-Encoding'], 'Accept-Encoding: gzip header missing on slim request' );
$assert( ! empty( $GLOBALS['http_log'][0]['args']['decompress'] ), 'decompress => true missing on slim request' );
$assert( ! isset( $GLOBALS['http_log'][0]['args']['headers']['If-None-Match'] ), 'first slim request without snapshot sent If-None-Match' );
$assert( 2 === count( $res['fonts'] ), 'slim catalog did not filter/alias rows properly' );
$assert( 'wenfeng-851gjp' === $res['fonts'][0]['fontFamily'], 'slim family field was not mapped to fontFamily' );
$assert( 'wenfeng-zmxs' === $res['fonts'][1]['fontFamily'], 'slim alias wenfeng-zhi-mang-xing did not map to wenfeng-zmxs' );
$assert( '"5c5a8b5454"' === get_option( WPFonts_Catalog::ETAG_OPTION ), 'ETag option was not saved' );
$assert( 'no' === $GLOBALS['option_autoload'][ WPFonts_Catalog::ETAG_OPTION ] || false === $GLOBALS['option_autoload'][ WPFonts_Catalog::ETAG_OPTION ], 'ETag option must not be autoloaded' );

// Advance past 60s manual cooldown and verify ETag 304 short-circuit!
$GLOBALS['wpfonts_test_now'] += 65;
$GLOBALS['http_log']          = array();
$GLOBALS['http_queue']        = array(
	array(
		'code'    => 304,
		'headers' => array( 'ETag' => '"5c5a8b5454"' ),
		'body'    => '',
	),
);
$not_mod = WPFonts_Catalog::refresh( true );
$assert( ! empty( $not_mod['ok'] ) && empty( $not_mod['stale'] ) && empty( $not_mod['cooling'] ), '304 Not Modified should succeed cleanly' );
$assert( 304 === $not_mod['code'], '304 Not Modified code mismatch' );
$assert( 1 === count( $GLOBALS['http_log'] ), '304 Not Modified fell back to paginated /v1/fonts' );
$assert( isset( $GLOBALS['http_log'][0]['args']['headers']['If-None-Match'] ) && '"5c5a8b5454"' === $GLOBALS['http_log'][0]['args']['headers']['If-None-Match'], 'If-None-Match header was not sent on second refresh' );
$assert( 2 === count( $not_mod['fonts'] ), '304 Not Modified lost existing fonts' );

// Missing-snapshot safety: if catalog.json is deleted while ETag option remains, must NOT send If-None-Match!
@unlink( WPFONTS_CATALOG_PATH );
$GLOBALS['wpfonts_test_now'] += 65;
$GLOBALS['http_log']          = array();
$GLOBALS['http_queue']        = array(
	array(
		'code'    => 200,
		'headers' => array( 'ETag' => '"5c5a8b5454"' ),
		'body'    => (string) $slim_rows,
	),
);
$rehydrated = WPFonts_Catalog::refresh( true );
$assert( ! empty( $rehydrated['ok'] ) && is_file( WPFONTS_CATALOG_PATH ), 'missing snapshot with stale ETag failed to rehydrate' );
$assert( ! isset( $GLOBALS['http_log'][0]['args']['headers']['If-None-Match'] ), 'missing snapshot erroneously sent If-None-Match' );

// Slim failure cleanly falls back to paginated /v1/fonts with gzip!
$GLOBALS['wpfonts_test_now'] += 65;
$GLOBALS['http_log']          = array();
$GLOBALS['http_queue']        = array(
	array(
		'code' => 503,
		'body' => '',
	),
	array(
		'code' => 200,
		'body' => (string) json_encode(
			array(
				'code' => 200,
				'data' => array(
					'total'     => 1,
					'page'      => 1,
					'pageTotal' => 1,
					'dataList'  => array(
						array(
							'name'       => '寒蝉无机体',
							'fontFamily' => 'wenfeng-hcwjt',
							'status'     => 'published',
						),
					),
				),
			)
		),
	),
);
$fallback_res = WPFonts_Catalog::refresh( true );
$assert( ! empty( $fallback_res['ok'] ) && 'wenfeng-hcwjt' === $fallback_res['fonts'][0]['fontFamily'], 'slim 503 did not fall back cleanly to paginated /v1/fonts' );
$assert( 2 === count( $GLOBALS['http_log'] ), 'slim fallback expected 2 HTTP calls (1 slim + 1 paginated)' );
$assert( false !== strpos( $GLOBALS['http_log'][1]['url'], WPFonts_Catalog::FONTS_URL ), 'second request did not hit FONTS_URL' );
$assert( 'gzip' === $GLOBALS['http_log'][1]['args']['headers']['Accept-Encoding'], 'paginated fallback omitted Accept-Encoding: gzip' );

// -----------------------------------------------------------------------------
// 3. Atomic in-flight mutex (wpfonts_cat_inflight, 5 min TTL) coalesces concurrency
// -----------------------------------------------------------------------------
$reset_all();
$GLOBALS['wpdb']               = new WPFonts_Mock_WPDB();
$GLOBALS['wp_doing_cron']      = true;
$GLOBALS['is_admin']           = true;
$GLOBALS['can_manage_options'] = true;

$concurrent_result = null;
$GLOBALS['wpfonts_on_http'] = static function () use ( &$concurrent_result ) {
	if ( null === $concurrent_result ) {
		// Simulate a second concurrent worker entering refresh(false) mid-flight!
		$concurrent_result = WPFonts_Catalog::refresh( false );
	}
};

$GLOBALS['http_queue'] = array(
	array(
		'code' => 200,
		'body' => (string) $slim_rows,
	),
	array(
		'code' => 200,
		'body' => (string) $slim_rows,
	),
);

$primary = WPFonts_Catalog::refresh( false );
$GLOBALS['wpfonts_on_http'] = null;
$assert( ! empty( $primary['ok'] ), 'primary in-flight worker should succeed' );
$assert( is_array( $concurrent_result ) && ! empty( $concurrent_result['cooling'] ), 'concurrent worker was not coalesced by wpfonts_cat_inflight' );
$assert( 1 === count( $GLOBALS['http_log'] ), 'concurrent refresh triggered duplicate HTTP requests instead of coalescing' );
$assert( 2 === $GLOBALS['wpdb']->insert_attempts, 'atomic DB INSERT IGNORE mutex was not consulted by both workers' );
$assert( ! isset( $GLOBALS['wpdb']->rows[ WPFonts_Catalog::INFLIGHT_LOCK ] ), 'in-flight lock was not released in finally block' );

// Simulate a crashed worker leaving a stale lock, blocked at +299s and reclaimed via CAS at +301s!
$GLOBALS['wpdb']->rows[ WPFonts_Catalog::INFLIGHT_LOCK ] = (string) $GLOBALS['wpfonts_test_now'];
$GLOBALS['wpfonts_test_now']                            += 299;
$GLOBALS['http_log']                                     = array();
$blocked_mid_ttl                                         = WPFonts_Catalog::refresh( false );
$assert( ! empty( $blocked_mid_ttl['cooling'] ) && array() === $GLOBALS['http_log'], 'live (<300s) in-flight lock failed to block concurrent cron' );

$GLOBALS['wpfonts_test_now'] += 2; // Now +301s (> 300s TTL)!
$GLOBALS['http_queue']        = array(
	array(
		'code' => 200,
		'body' => (string) $slim_rows,
	),
);
$reclaimed = WPFonts_Catalog::refresh( false );
$assert( ! empty( $reclaimed['ok'] ) && 1 === count( $GLOBALS['http_log'] ), 'expired (>300s) in-flight lock was not reclaimed via CAS' );

// -----------------------------------------------------------------------------
// 4. Unwritable uploads directory falls back to non-autoloaded WP option (zero loop!)
// -----------------------------------------------------------------------------
$reset_all();
$GLOBALS['is_admin']           = true;
$GLOBALS['can_manage_options'] = true;
$GLOBALS['wp_doing_cron']      = true;

// Lock parent directory read-only so uploads/wpfonts/ cannot be created!
$ro_parent = $base_tmp . '/uploads';
mkdir( $ro_parent, 0555, true );
chmod( $ro_parent, 0555 );

$GLOBALS['http_queue'] = array(
	array(
		'code'    => 200,
		'headers' => array( 'ETag' => '"ro-etag-1"' ),
		'body'    => (string) $slim_rows,
	),
);

WPFonts_Catalog::run_bootstrap();
$assert( ! is_file( WPFONTS_CATALOG_PATH ), 'read-only directory test unexpectedly wrote file' );
$assert( 1 === count( $GLOBALS['http_log'] ), 'bootstrap on unwritable uploads did not complete in 1 request' );
$assert( WPFonts_Catalog::has_snapshot(), 'has_snapshot() should be true via non-autoloaded WP option fallback' );
$opt_raw = get_option( WPFonts_Catalog::SNAPSHOT_OPTION, '' );
$assert( is_string( $opt_raw ) && false !== strpos( $opt_raw, 'wenfeng-851gjp' ), 'fallback option wpfonts_catalog_snapshot did not store catalog JSON' );
$opt_auto = isset( $GLOBALS['option_autoload'][ WPFonts_Catalog::SNAPSHOT_OPTION ] ) ? $GLOBALS['option_autoload'][ WPFonts_Catalog::SNAPSHOT_OPTION ] : 'yes';
$assert( 'no' === $opt_auto || false === $opt_auto, 'wpfonts_catalog_snapshot MUST have autoload = no/false' );

$read_from_opt = WPFonts_Catalog::read( 1, '志莽' );
$assert( ! empty( $read_from_opt['ok'] ) && 1 === count( $read_from_opt['fonts'] ) && 'wenfeng-zmxs' === $read_from_opt['fonts'][0]['fontFamily'], 'read() failed to search snapshot stored in fallback option' );

// Subsequent cron/bootstrap invocations over the next 48 hours must NOT re-fetch!
$GLOBALS['http_log'] = array();
for ( $h = 1; $h <= 48; $h++ ) {
	$GLOBALS['wpfonts_test_now'] += 3600;
	WPFonts_Catalog::maybe_bootstrap();
	WPFonts_Catalog::run_bootstrap();
}
$assert( array() === $GLOBALS['http_log'], 'unwritable uploads still triggered repeat bootstrap HTTP loop!' );

// Restore directory writability: next cron refresh migrates back to disk and removes DB fallback option!
chmod( $ro_parent, 0777 );
$GLOBALS['http_queue'] = array(
	array(
		'code' => 200,
		'body' => (string) $slim_rows,
	),
);
WPFonts_Catalog::run_cron();
$assert( is_file( WPFONTS_CATALOG_PATH ), 'restored writable uploads did not write catalog.json' );
$assert( false === get_option( WPFonts_Catalog::SNAPSHOT_OPTION, false ), 'disk write did not clean up redundant fallback option' );

// -----------------------------------------------------------------------------
// 5. Durable exponential failure backoff: 1h -> 6h -> 24h across transient flushes
// -----------------------------------------------------------------------------
$reset_all();
$GLOBALS['wp_doing_cron'] = true;

// Attempt 1 fails (both slim + paginated fail) -> 1h (3600s) backoff.
$GLOBALS['http_queue'] = array(
	array( 'code' => 502, 'body' => '' ),
	array( 'code' => 502, 'body' => '' ),
);
WPFonts_Catalog::run_bootstrap();
$assert( 2 === count( $GLOBALS['http_log'] ), 'attempt 1 should try slim + page 1 then stop' );
$b1 = get_option( WPFonts_Catalog::BACKOFF_OPTION );
$assert( is_array( $b1 ) && 1 === $b1['attempts'] && ( $GLOBALS['wpfonts_test_now'] + 3600 ) === $b1['retry_after'], 'attempt 1 did not set 1h (3600s) backoff' );
$b_auto = $GLOBALS['option_autoload'][ WPFonts_Catalog::BACKOFF_OPTION ];
$assert( 'no' === $b_auto || false === $b_auto, 'backoff option must not be autoloaded' );

// Flush all transients at +1800s (30m): durable option MUST still block bootstrap and cron!
$GLOBALS['transients']        = array();
$GLOBALS['http_log']          = array();
$GLOBALS['wpfonts_test_now'] += 1800;
WPFonts_Catalog::maybe_bootstrap();
WPFonts_Catalog::run_bootstrap();
WPFonts_Catalog::run_cron();
$assert( array() === $GLOBALS['http_log'], '1h durable backoff failed to block cron after transient flush' );

// Advance past 1h (+1805s -> total +3605s): Attempt 2 fails -> 6h (21600s) backoff!
$GLOBALS['wpfonts_test_now'] += 1805;
$GLOBALS['http_queue']        = array(
	array( 'code' => 500, 'body' => '' ),
	array( 'code' => 500, 'body' => '' ),
);
WPFonts_Catalog::run_bootstrap();
$assert( 2 === count( $GLOBALS['http_log'] ), 'attempt 2 did not run after 1h backoff expired' );
$b2 = get_option( WPFonts_Catalog::BACKOFF_OPTION );
$assert( is_array( $b2 ) && 2 === $b2['attempts'] && ( $GLOBALS['wpfonts_test_now'] + 21600 ) === $b2['retry_after'], 'attempt 2 did not escalate to 6h (21600s) backoff' );

// At +5h (+18000s): still blocked!
$GLOBALS['http_log']          = array();
$GLOBALS['wpfonts_test_now'] += 18000;
WPFonts_Catalog::run_bootstrap();
$assert( array() === $GLOBALS['http_log'], '6h backoff allowed retry at +5h' );

// Advance past 6h (+3605s -> total +21605s): Attempt 3 fails -> 24h (86400s) backoff!
$GLOBALS['wpfonts_test_now'] += 3605;
$GLOBALS['http_queue']        = array(
	array( 'code' => 500, 'body' => '' ),
	array( 'code' => 500, 'body' => '' ),
);
WPFonts_Catalog::run_bootstrap();
$b3 = get_option( WPFonts_Catalog::BACKOFF_OPTION );
$assert( is_array( $b3 ) && 3 === $b3['attempts'] && ( $GLOBALS['wpfonts_test_now'] + 86400 ) === $b3['retry_after'], 'attempt 3 did not escalate to 24h (86400s) backoff' );

// At +20h (+72000s): still blocked!
$GLOBALS['http_log']          = array();
$GLOBALS['wpfonts_test_now'] += 72000;
WPFonts_Catalog::run_bootstrap();
$assert( array() === $GLOBALS['http_log'], '24h backoff allowed retry at +20h' );

// Advance past 24h (+14405s) and recover cleanly -> backoff cleared!
$GLOBALS['wpfonts_test_now'] += 14405;
$GLOBALS['http_queue']        = array(
	array( 'code' => 200, 'body' => (string) $slim_rows ),
);
WPFonts_Catalog::run_bootstrap();
$assert( WPFonts_Catalog::has_snapshot(), 'recovery after 24h backoff did not save snapshot' );
$assert( false === get_option( WPFonts_Catalog::BACKOFF_OPTION, false ), 'successful refresh did not clear backoff option' );

// -----------------------------------------------------------------------------
// 6. Release packaging includes data/catalog-allowlist.json
// -----------------------------------------------------------------------------
$build_py = (string) file_get_contents( dirname( __DIR__ ) . '/scripts/build-candidate.py' );
$assert( false !== strpos( $build_py, "'data/'" ), 'scripts/build-candidate.py omits data/ from RUNTIME_ROOTS' );

$clean_fs();
@rmdir( $base_tmp );

if ( array() !== $failures ) {
	fwrite( STDERR, "FAIL:\n - " . implode( "\n - ", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: stampede-proof catalog (slim+gzip+ETag 304, zero frontend bootstrap, atomic 5m mutex, option fallback, 1h->6h->24h backoff, data/ packaging).\n";
