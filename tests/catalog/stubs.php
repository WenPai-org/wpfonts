<?php
/**
 * WordPress and WPFonts_Settings stubs for catalog.php.
 */

$GLOBALS['is_admin']    = true;
$GLOBALS['transients']  = array();
$GLOBALS['http_log']    = array();
$GLOBALS['http_queue']  = array();
$GLOBALS['http_writes'] = array();

/**
 * Transport error stand-in.
 */
class WP_Error {

	/**
	 * @param string $code Code.
	 * @param string $message Message.
	 */
	public function __construct( $code = '', $message = '' ) {
		unset( $code, $message );
	}
}

/**
 * @return bool
 */
function is_admin() {
	return ! empty( $GLOBALS['is_admin'] );
}

/**
 * @param mixed $thing Thing.
 * @return bool
 */
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/**
 * @param string $url URL.
 * @param array  $args Args.
 * @return array|WP_Error
 */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http_log'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( array() === $GLOBALS['http_queue'] ) {
		return new WP_Error( 'http', 'empty' );
	}
	return array_shift( $GLOBALS['http_queue'] );
}

/**
 * @param array $response Response.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['code'] ) ? (int) $response['code'] : 0;
}

/**
 * @param array $response Response.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

/**
 * @param string $key Key.
 * @return mixed
 */
function get_transient( $key ) {
	if ( array_key_exists( $key, $GLOBALS['transients'] ) ) {
		return $GLOBALS['transients'][ $key ];
	}
	return false;
}

/**
 * @param string $key Key.
 * @param mixed  $value Value.
 * @param int    $ttl TTL.
 * @return bool
 */
function set_transient( $key, $value, $ttl ) {
	$GLOBALS['transients'][ $key ] = $value;
	$GLOBALS['http_writes'][]      = array( $key, $value, (int) $ttl );
	return true;
}

/**
 * @param array  $args Args.
 * @param string $url URL.
 * @return string
 */
function add_query_arg( $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}

/**
 * @return bool
 */
function wp_doing_cron() {
	return ! empty( $GLOBALS['wp_doing_cron'] );
}

/**
 * @param mixed $data Data.
 * @param int   $options Options.
 * @param int   $depth Depth.
 * @return string|false
 */
function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

/**
 * @param string $hook Hook.
 * @return int|false
 */
function wp_next_scheduled( $hook ) {
	if ( isset( $GLOBALS['wpfonts_cron_events'][ $hook ] ) ) {
		return $GLOBALS['wpfonts_cron_events'][ $hook ];
	}
	return false;
}

/**
 * @param int    $timestamp Timestamp.
 * @param string $recurrence Recurrence.
 * @param string $hook Hook.
 * @return bool
 */
function wp_schedule_event( $timestamp, $recurrence, $hook ) {
	$GLOBALS['wpfonts_cron_events'][ $hook ] = $timestamp;
	$GLOBALS['wpfonts_schedule_log'][]       = array( (int) $timestamp, (string) $recurrence, (string) $hook );
	return true;
}

/**
 * @param int    $timestamp Timestamp.
 * @param string $hook Hook.
 * @return bool
 */
function wp_schedule_single_event( $timestamp, $hook ) {
	$GLOBALS['wpfonts_cron_events'][ $hook ] = $timestamp;
	$GLOBALS['wpfonts_schedule_log'][]       = array( (int) $timestamp, 'single', (string) $hook );
	return true;
}

/**
 * @param string $hook  Filter name.
 * @param mixed  $value Value.
 * @return mixed
 */
function apply_filters( $hook, $value ) {
	if ( 'wpfonts_slim_catalog_url' === $hook && array_key_exists( 'wpfonts_slim_url_override', $GLOBALS ) ) {
		return $GLOBALS['wpfonts_slim_url_override'];
	}
	return $value;
}

/**
 * @param array  $response Response.
 * @param string $header   Header name.
 * @return string
 */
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

$GLOBALS['wpfonts_slim_url_override'] = '';

$catalog_dir = sys_get_temp_dir() . '/wpfonts-catalog-' . getmypid();
if ( ! is_dir( $catalog_dir ) && ! mkdir( $catalog_dir, 0777, true ) && ! is_dir( $catalog_dir ) ) {
	fwrite( STDERR, "Could not create catalog temp dir.\n" );
	exit( 1 );
}
define( 'WPFONTS_CATALOG_PATH', $catalog_dir . '/catalog.json' );
$GLOBALS['wpfonts_cron_events'] = array();
$GLOBALS['wpfonts_schedule_log'] = array();
$GLOBALS['wp_doing_cron']        = false;

/**
 * Saved key for the 401 retry. Not the real settings class.
 */
class WPFonts_Settings {

	/**
	 * @return string
	 */
	public static function api_key() {
		return isset( $GLOBALS['wpfonts_test_key'] ) ? (string) $GLOBALS['wpfonts_test_key'] : '';
	}
}
