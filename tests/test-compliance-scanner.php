<?php
/**
 * Standalone unit tests for WPFonts_Compliance_Scanner.
 *
 * Verifies:
 * 1. Theme style.css + theme.json + WPFonts settings extraction, dedup, and generic-family skipping.
 * 2. Live wire payload formatting, redirection=0, timeout=15, optional ecosystem key, and Ed25519 passthrough.
 * 3. Offline fallback against data/catalog-allowlist.json on HTTP error/unreachable without 500 or secret echo.
 * 4. Admin AJAX manage_options capability + nonce verification guards and zero secret leakage.
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly.\n" );
	exit( 1 );
}

$root = dirname( __DIR__ );
define( 'ABSPATH', $root . '/' );
define( 'WPFONTS_VERSION', '1.3.0' );
define( 'WPFONTS_DIR_PATH', $root . '/' );
define( 'WPFONTS_DIR_URL', 'https://example.test/wp-content/plugins/wpfonts/' );

$GLOBALS['wpfonts_test_can_manage'] = true;
$GLOBALS['wpfonts_test_nonce_ok']   = true;
$GLOBALS['wpfonts_test_json_reply'] = null;
$GLOBALS['wpfonts_test_theme_dir']  = '';

class WPFonts_Compliance_Test_Halt extends Exception {}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		unset( $domain );
		return (string) $text;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return 'manage_options' === $cap && ! empty( $GLOBALS['wpfonts_test_can_manage'] );
	}
}
if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action ) {
		if ( 'wpfonts_compliance_scan' !== $action || empty( $GLOBALS['wpfonts_test_nonce_ok'] ) ) {
			throw new WPFonts_Compliance_Test_Halt( 'nonce_failed' );
		}
		return 1;
	}
}
if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data = null, $status = 200 ) {
		$GLOBALS['wpfonts_test_json_reply'] = array( 'success' => false, 'status' => $status, 'data' => $data );
		throw new WPFonts_Compliance_Test_Halt( 'json_error' );
	}
}
if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data = null, $status = 200 ) {
		$GLOBALS['wpfonts_test_json_reply'] = array( 'success' => true, 'status' => $status, 'data' => $data );
		throw new WPFonts_Compliance_Test_Halt( 'json_success' );
	}
}
if ( ! function_exists( 'get_stylesheet_directory' ) ) {
	function get_stylesheet_directory() {
		return (string) $GLOBALS['wpfonts_test_theme_dir'];
	}
}
if ( ! function_exists( 'get_template_directory' ) ) {
	function get_template_directory() {
		return (string) $GLOBALS['wpfonts_test_theme_dir'];
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $show = '' ) {
		return 'name' === $show ? '文派测试站点' : '';
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://demo.wpcy.test' . $path;
	}
}

require_once $root . '/includes/class-wpfonts-compliance-scanner.php';

$failures = array();
$checks   = 0;
$assert   = static function ( $cond, $msg ) use ( &$failures, &$checks ) {
	++$checks;
	if ( ! $cond ) {
		$failures[] = $msg;
	}
};

// 1. Theme style.css + theme.json + configured WPFonts extraction, normalization & generic filtering.
$tmp_dir = sys_get_temp_dir() . '/wpfonts-compliance-test-' . getmypid();
@mkdir( $tmp_dir, 0777, true );
file_put_contents(
	$tmp_dir . '/style.css',
	"/* font-family: 'CommentedOutFont', serif; */\n"
	. "body { font-family: 'Inter', 'wenfeng-syhtsc', -apple-system, system-ui, sans-serif !important; }\n"
	. "code { font-family: var(--wp--preset--font-family--mono), 'JetBrains Mono', monospace; }\n"
	. "h1 { font-family: 'MyCustomBrandFace', serif, inherit; }\n"
);
file_put_contents(
	$tmp_dir . '/theme.json',
	json_encode(
		array(
			'version'  => 3,
			'settings' => array(
				'typography' => array(
					'fontFamilies' => array(
						'theme' => array(
							array(
								'slug'       => 'wenfeng-systsc',
								'fontFamily' => '"思源宋体", serif',
							),
							array(
								'slug'       => 'body-sans',
								'fontFamily' => '"Inter", sans-serif',
							),
						),
					),
				),
			),
			'styles'   => array(
				'typography' => array(
					'fontFamily' => '"wenfeng-ibmps", sans-serif',
				),
			),
		)
	)
);

$collected = WPFonts_Compliance_Scanner::collect_families(
	array( $tmp_dir ),
	array(
		'family'       => 'wenfeng-975yt',
		'faces'        => array( array( 'family' => 'wenfeng-syhtsc' ) ),
		'cjk_fallback' => 'cloud:wenfeng-dyh',
	)
);

$assert( in_array( 'wenfeng-inter', $collected, true ), 'Inter should resolve to wenfeng-inter via catalog allowlist.' );
$assert( in_array( 'wenfeng-syhtsc', $collected, true ), 'wenfeng-syhtsc should be collected.' );
$assert( in_array( 'wenfeng-jetbrainsmono', $collected, true ), 'JetBrains Mono should resolve to wenfeng-jetbrainsmono.' );
$assert( in_array( 'wenfeng-systsc', $collected, true ), 'theme.json 思源宋体 should resolve to wenfeng-systsc.' );
$assert( in_array( 'wenfeng-ibmps', $collected, true ), 'styles.typography.fontFamily wenfeng-ibmps should be collected.' );
$assert( in_array( 'wenfeng-975yt', $collected, true ), 'WPFonts setting family should be collected.' );
$assert( in_array( 'wenfeng-dyh', $collected, true ), 'WPFonts cjk_fallback cloud:wenfeng-dyh should be collected.' );
$assert( in_array( 'MyCustomBrandFace', $collected, true ), 'Custom non-generic theme font should be preserved for audit.' );
$assert( ! in_array( 'CommentedOutFont', $collected, true ), 'Commented CSS font-family must be ignored.' );
foreach ( array( 'sans-serif', 'serif', 'monospace', 'system-ui', '-apple-system', 'inherit' ) as $generic ) {
	$assert( ! in_array( $generic, $collected, true ), "Generic family {$generic} must be skipped." );
}
$assert( count( $collected ) === count( array_unique( array_map( 'strtolower', $collected ) ) ), 'Collected families must be deduplicated.' );

// Cap at MAX_FAMILIES (60).
$many = array();
for ( $i = 1; $i <= 75; $i++ ) {
	$many[] = 'wenfeng-custom-' . $i;
}
$capped = WPFonts_Compliance_Scanner::scan( $many, array( 'offline' => true ) );
$assert( 60 === count( $capped['families'] ), 'Scanner must cap families at 60.' );

// 2. Wire payload formatting, redirection=0, optional ecosystem key, Ed25519 attestation passthrough.
$secret_key = 'wf_eco_secret_test_value_999';
putenv( 'WINDFONTS_ECOSYSTEM_KEY=' . $secret_key );
$captured_url  = '';
$captured_args = array();
$live_result   = WPFonts_Compliance_Scanner::scan(
	array( 'wenfeng-syhtsc', 'MyCustomBrandFace' ),
	array(
		'site_name' => '文派测试站点',
		'site_url'  => 'https://demo.wpcy.test/',
		'transport' => static function ( $url, $args ) use ( &$captured_url, &$captured_args ) {
			$captured_url  = $url;
			$captured_args = $args;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'ok'             => true,
						'summary'        => array( 'total' => 1, 'passCount' => 1, 'overallStatus' => 'pass' ),
						'attestation'    => array(
							'signed'               => true,
							'algorithm'            => 'Ed25519',
							'payloadSha256'        => 'deadbeef',
							'signature'            => 'sigBase64==',
							'publicKeyFingerprint' => 'sha256:0123456789abcdef',
						),
						'items'          => array(
							array( 'family' => 'wenfeng-syhtsc', 'found' => true, 'status' => 'pass' ),
						),
						'markdownReport' => "# 全站字体商用合规清单\n\n- `wenfeng-syhtsc` 通过",
					)
				),
			);
		},
	)
);
putenv( 'WINDFONTS_ECOSYSTEM_KEY' );

$assert( WPFonts_Compliance_Scanner::REPORT_URL === $captured_url, 'Must POST to https://api.windfonts.com/v1/compliance/report.' );
$assert( 0 === $captured_args['redirection'], 'Must enforce redirection=0.' );
$assert( 15 === $captured_args['timeout'], 'Must enforce timeout=15.' );
$assert( 'application/json' === $captured_args['headers']['Content-Type'], 'Must send Content-Type: application/json.' );
$assert( $secret_key === ( $captured_args['headers']['X-WindFonts-Ecosystem-Key'] ?? '' ), 'Must send X-WindFonts-Ecosystem-Key when env is defined.' );
$sent_body = json_decode( (string) $captured_args['body'], true );
$assert( array( 'wenfeng-syhtsc' ) === ( $sent_body['families'] ?? null ), 'Wire body must send canonical wenfeng-* families.' );
$assert( 'online' === ( $sent_body['mode'] ?? '' ), 'Wire body mode must default to online.' );
$assert( '文派测试站点' === ( $sent_body['site_name'] ?? '' ), 'Wire body must include site_name.' );
$assert( 'https://demo.wpcy.test/' === ( $sent_body['site_url'] ?? '' ), 'Wire body must include site_url.' );
$assert( 'remote_api' === $live_result['source'], 'Live 200 must return source=remote_api.' );
$assert( true === ( $live_result['attestation']['signed'] ?? false ), 'Ed25519 signed flag must pass through.' );
$assert( 'sha256:0123456789abcdef' === ( $live_result['attestation']['publicKeyFingerprint'] ?? '' ), 'Ed25519 fingerprint must pass through.' );
$assert( false === strpos( (string) json_encode( $live_result ), $secret_key ), 'Ecosystem secret must never be echoed in result.' );

// Verify ecosystem header omitted when env/constant unset.
$no_key_args = WPFonts_Compliance_Scanner::build_request_args( array( 'wenfeng-syhtsc' ) );
$assert( ! isset( $no_key_args['headers']['X-WindFonts-Ecosystem-Key'] ), 'Ecosystem header must be omitted when not configured.' );

// 3. Offline fallback on remote HTTP 503 against bundled catalog-allowlist.json.
putenv( 'WINDFONTS_ECOSYSTEM_KEY=' . $secret_key );
$fallback = WPFonts_Compliance_Scanner::scan(
	array( 'wenfeng-syhtsc', 'UnknownLocalFont' ),
	array(
		'site_name' => '离线测试站',
		'site_url'  => 'https://offline.wpcy.test/',
		'transport' => static function () {
			return array( 'response' => array( 'code' => 503 ), 'body' => 'upstream down' );
		},
	)
);
putenv( 'WINDFONTS_ECOSYSTEM_KEY' );

$assert( 'offline_fallback' === $fallback['source'], 'Remote 503 must degrade to source=offline_fallback.' );
$assert( false === ( $fallback['attestation']['signed'] ?? true ), 'Offline fallback must set attestation.signed=false.' );
$assert( 2 === count( $fallback['items'] ), 'Offline fallback must evaluate all detected families.' );
$assert( 'pass' === $fallback['items'][0]['status'] && true === $fallback['items'][0]['found'], 'Allowlisted wenfeng-syhtsc must match locally.' );
$assert( 'unknown' === $fallback['items'][1]['status'] && false === $fallback['items'][1]['found'], 'Unknown font must be marked unknown.' );
$md = (string) $fallback['markdownReport'];
$assert( false !== strpos( $md, 'wenfeng-syhtsc' ) && false !== strpos( $md, 'app.windfonts.com' ) && false !== strpos( $md, 'wenfeng.org' ), 'Offline Markdown must include families and platform references.' );
foreach ( array( $secret_key, 'WindFonts', "\xE2\x80\x94" ) as $bad ) {
	$assert( false === strpos( $md, $bad ), 'Offline Markdown leaked forbidden token.' );
}

// 4. AJAX capability + nonce guard tests.
$GLOBALS['wpfonts_test_theme_dir']  = $tmp_dir;
$GLOBALS['wpfonts_test_can_manage'] = false;
$GLOBALS['wpfonts_test_nonce_ok']   = true;
try {
	WPFonts_Compliance_Scanner::ajax_scan();
} catch ( WPFonts_Compliance_Test_Halt $e ) {
	// Expected halt.
}
$assert( false === ( $GLOBALS['wpfonts_test_json_reply']['success'] ?? true ) && 403 === ( $GLOBALS['wpfonts_test_json_reply']['status'] ?? 0 ), 'Non-admin AJAX call must fail with 403.' );

$GLOBALS['wpfonts_test_can_manage'] = true;
$GLOBALS['wpfonts_test_nonce_ok']   = false;
$nonce_caught                       = false;
try {
	WPFonts_Compliance_Scanner::ajax_scan();
} catch ( WPFonts_Compliance_Test_Halt $e ) {
	$nonce_caught = ( 'nonce_failed' === $e->getMessage() );
}
$assert( $nonce_caught, 'Bad AJAX nonce must be rejected.' );

$GLOBALS['wpfonts_test_can_manage'] = true;
$GLOBALS['wpfonts_test_nonce_ok']   = true;
try {
	WPFonts_Compliance_Scanner::ajax_scan();
} catch ( WPFonts_Compliance_Test_Halt $e ) {
	// Expected halt.
}
$assert( true === ( $GLOBALS['wpfonts_test_json_reply']['success'] ?? false ), 'Authorized AJAX scan must succeed cleanly.' );
$assert( 'offline_fallback' === ( $GLOBALS['wpfonts_test_json_reply']['data']['source'] ?? '' ), 'Authorized CLI AJAX scan without wp_remote_post must degrade to offline_fallback.' );

@unlink( $tmp_dir . '/style.css' );
@unlink( $tmp_dir . '/theme.json' );
@rmdir( $tmp_dir );

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

printf( "PASS: WPFonts_Compliance_Scanner verified (%d assertions: CSS/theme.json extraction, live Ed25519 wire contract, offline allowlist fallback, capability/nonce guards, zero secret echo).\n", $checks );
