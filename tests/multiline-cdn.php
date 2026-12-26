<?php
/**
 * Lane M3 unit & security tests:
 * 1. Multi-region routing (`cn` default, `hk` keyless, `en`, `jp`, `auto` -> `cdn.windfonts.com`, `pro` -> `pro.windfonts.com`).
 * 2. Enterprise `custom_cdn_host` strict FQDN validation (rejects IP/port/path/query/userinfo/localhost/.local/.internal) & single-arg `host($region)` compatibility.
 * 3. `WPFonts_Catalog` & `WPFonts_Health` pinned to official WindFonts endpoints; `probe_url()` SSRF defense (`wp_safe_remote_get`, `redirection => 0`, `reject_unsafe_urls => true`).
 * 4. Browser line-probe UI & JS module (`GET /api/ping` -> 404 `HEAD` static fallback, 2-sample warm RTT, `auto`/`pro` disabled in Stage 1, zero `custom_cdn_host` background requests).
 * 5. `pro` line `crossorigin="anonymous"`, 1-RTT absolute `https://` guard, and CSP-safe `wpfonts_async_stylesheet` + `<noscript>` fallback.
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly.\n" );
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
$root = dirname( __DIR__ );

define( 'WPFONTS_VERSION', '1.3.0' );
define( 'WPFONTS_DIR_PATH', $root . '/' );
define( 'WPFONTS_DIR_URL', 'https://example.test/wp-content/plugins/wpfonts/' );
define( 'WPFONTS_BASENAME', 'wpfonts/wpfonts.php' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['fixture_options']      = array();
$GLOBALS['wpfonts_transients']   = array();
$GLOBALS['wpfonts_is_admin']     = false;
$GLOBALS['wpfonts_filters']      = array();
$GLOBALS['wpfonts_http_calls']   = array();
$GLOBALS['wpfonts_enqueued_js']  = array();
$GLOBALS['wpfonts_enqueued_css'] = array();
$GLOBALS['wpfonts_singular']     = true;
$GLOBALS['wpfonts_blog_name']    = '文派茶馆';
$GLOBALS['wpfonts_post_title']   = '兰亭集序';
$GLOBALS['wpfonts_post_content'] = '<h2 class="has-wenfeng-ddjbt-font-family">群贤毕至</h2><p>少长咸集</p>';

require __DIR__ . '/render-fixtures/stubs.php';

function is_admin() { return ! empty( $GLOBALS['wpfonts_is_admin'] ); }
function is_user_logged_in() { return false; }
function is_singular() { return ! empty( $GLOBALS['wpfonts_singular'] ); }
function get_post() { return (object) array( 'post_content' => $GLOBALS['wpfonts_post_content'] ); }
function get_the_title() { return (string) $GLOBALS['wpfonts_post_title']; }
function get_bloginfo( $show = '' ) { return 'name' === $show ? (string) $GLOBALS['wpfonts_blog_name'] : ''; }
function wp_get_global_styles() { return array(); }
function determine_locale() { return 'zh_CN'; }
function get_locale() { return 'zh_CN'; }
function get_current_user_id() { return 1; }
function register_setting( $g, $n, $a = array() ) { unset( $g, $n, $a ); }
function esc_url_raw( $url ) { return trim( (string) $url ); }
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['fixture_options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['fixture_options'][ $name ] );
	return true;
}
function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['wpfonts_transients'] ) ? $GLOBALS['wpfonts_transients'][ $key ] : false;
}
function set_transient( $key, $value, $ttl = 0 ) {
	unset( $ttl );
	$GLOBALS['wpfonts_transients'][ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['wpfonts_transients'][ $key ] );
	return true;
}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	unset( $deps, $ver );
	$GLOBALS['wpfonts_enqueued_css'][ $handle ] = $src;
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	unset( $deps, $ver, $in_footer );
	$GLOBALS['wpfonts_enqueued_js'][ $handle ] = $src;
}
function wp_register_script( $h, $s = '', $d = array(), $v = false, $f = false ) { unset( $h, $s, $d, $v, $f ); }
function wp_localize_script( $h, $n, $d ) { unset( $h, $n, $d ); }
function wp_create_nonce( $a = -1 ) { return 'nonce_' . $a; }
function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['wpfonts_filters'][ $hook ] ) ) {
		return $value;
	}
	foreach ( $GLOBALS['wpfonts_filters'][ $hook ] as $cb ) {
		$value = call_user_func_array( $cb, array_merge( array( $value ), $args ) );
	}
	return $value;
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['wpfonts_http_calls'][] = array( 'fn' => 'wp_remote_get', 'url' => $url, 'args' => $args );
	return array( 'response' => array( 'code' => 200 ), 'body' => '@font-face{font-family:"windfonts-ibmps";src:url(/a.woff2);}' );
}
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['wpfonts_http_calls'][] = array( 'fn' => 'wp_safe_remote_get', 'url' => $url, 'args' => $args );
	return array( 'response' => array( 'code' => 200 ), 'body' => '@font-face{font-family:"windfonts-ibmps";src:url(/a.woff2);}' );
}
function is_wp_error( $thing ) { unset( $thing ); return false; }
function wp_remote_retrieve_response_code( $r ) { return isset( $r['response']['code'] ) ? (int) $r['response']['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return isset( $r['body'] ) ? (string) $r['body'] : ''; }

require $root . '/lib/wenpai-admin-ui/php/load.php';
require $root . '/includes/class-wpfonts-link.php';
require $root . '/includes/class-wpfonts-health.php';
require $root . '/includes/class-wpfonts-settings.php';
require $root . '/includes/class-wpfonts-usage.php';
require $root . '/includes/class-wpfonts-catalog.php';
require $root . '/includes/class-wpfonts-packages.php';
require $root . '/includes/subset/class-wpfonts-precision-subset.php';
require $root . '/includes/class-wpfonts-library.php';
require $root . '/includes/class-wpfonts-cjk.php';
require $root . '/includes/class-wpfonts-embed.php';
require $root . '/includes/class-wpfonts-transfer.php';
require $root . '/includes/class-wpfonts-schema.php';
require $root . '/includes/class-wpfonts-admin.php';

$failures = array();
$assert   = static function ( $cond, $msg ) use ( &$failures ) {
	if ( ! $cond ) {
		$failures[] = $msg;
	}
};

// 1. Multi-region routing (`cn` default, `hk` keyless, `en`, `jp`, `auto`, `pro`) & legacy compatibility.
$defaults = WPFonts_Settings::defaults();
$assert( 'cn' === $defaults['region'] && '' === $defaults['custom_cdn_host'], 'default region must stay cn with empty custom_cdn_host' );

$expected_hosts = array(
	'cn'   => 'cn.windfonts.com',
	'hk'   => 'hk.windfonts.com',
	'en'   => 'en.windfonts.com',
	'jp'   => 'jp.windfonts.com',
	'auto' => 'cdn.windfonts.com',
	'pro'  => 'pro.windfonts.com',
);
$schema_fields  = WPFonts_Schema::fields();
$region_choices = $schema_fields['region']['choices'];
$live_ui_lines  = array( 'cn', 'hk', 'en', 'jp' );
foreach ( $expected_hosts as $reg => $host ) {
	$assert( $reg === WPFonts_Link::region( $reg ), "region({$reg}) failed" );
	$assert( $host === WPFonts_Link::host( $reg ), "single-arg host({$reg}) mismatch" );
	if ( in_array( $reg, $live_ui_lines, true ) ) {
		$assert( isset( $region_choices[ $reg ] ), "schema region choices missing live line {$reg}" );
	} else {
		$assert( ! isset( $region_choices[ $reg ] ), "schema region choices must omit unlaunched line {$reg}" );
	}
	$row = array( 'cdn_enabled' => 1, 'region' => $reg, 'family' => 'wenfeng-ibmps', 'subset' => 'zh-common', 'key_status' => '' );
	$url = WPFonts_Link::embed_url( $row );
	$assert( 'https://' . $host . '/api/css?family=wenfeng-ibmps&subset=zh-common' === $url, "{$reg} embed_url mismatch: {$url}" );
}
$assert( array_keys( $region_choices ) === $live_ui_lines, 'schema region UI must expose exactly the 4 live lines (cn, hk, en, jp)' );

// 2. Enterprise `custom_cdn_host` strict FQDN validation & host priority.
$assert( 'fonts.enterprise.com' === WPFonts_Link::clean_custom_host( '  https://Fonts.Enterprise.com/  ' ), 'valid https custom host rejected' );
$assert( 'cdn-1.sub.brand.co.jp' === WPFonts_Link::clean_custom_host( 'cdn-1.sub.brand.co.jp' ), 'valid multi-label FQDN rejected' );

$bad_hosts = array(
	'http://fonts.enterprise.com',
	'https://fonts.enterprise.com/api/css',
	'fonts.enterprise.com/subpath',
	'fonts.enterprise.com:8443',
	'fonts.enterprise.com?token=1',
	'fonts.enterprise.com#frag',
	'admin@fonts.enterprise.com',
	'127.0.0.1',
	'169.254.169.254',
	'0177.0.0.1',
	'[::1]',
	'localhost',
	'api.localhost',
	'printer.local',
	'metadata.internal',
	'router.lan',
	'nas.home.arpa',
	'-bad.com',
	'bad-.com',
	'//fonts.enterprise.com',
);
foreach ( $bad_hosts as $bad ) {
	$assert( '' === WPFonts_Link::clean_custom_host( $bad ), "hostile custom_cdn_host was not rejected: {$bad}" );
}

$cname_cfg = array(
	'cdn_enabled'     => 1,
	'region'          => 'hk',
	'custom_cdn_host' => 'https://fonts.acme.com/',
	'family'          => 'wenfeng-ibmps',
	'subset'          => 'zh-common',
);
$assert( 'hk.windfonts.com' === WPFonts_Link::host( 'hk' ), '1-arg host(hk) broken' );
$assert( 'fonts.acme.com' === WPFonts_Link::host( 'hk', $cname_cfg ), '2-arg host(hk, cname) did not prefer custom_cdn_host' );
$assert( 'https://fonts.acme.com/api/css?family=wenfeng-ibmps&subset=zh-common' === WPFonts_Link::embed_url( $cname_cfg ), 'custom_cdn_host embed_url mismatch' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://fonts.acme.com/api/css?family=wenfeng-ibmps&subset=zh-common' ), 'custom_cdn_host must not pass global 1-arg allowlist' );
$assert( WPFonts_Link::is_allowlisted( 'https://fonts.acme.com/api/css?family=wenfeng-ibmps&subset=zh-common', $cname_cfg ), 'custom_cdn_host must pass scoped allowlist' );

// 3. Catalog & Health pinned to official hosts + `probe_url` SSRF safe arguments.
$GLOBALS['fixture_options']['wpfonts_settings'] = $cname_cfg;
$GLOBALS['wpfonts_http_calls']                  = array();
WPFonts_Health::query( 'wf_test_valid_api_key_123456' );
$assert( 1 === count( $GLOBALS['wpfonts_http_calls'] ) && WPFonts_Link::KEY_STATUS_URL === $GLOBALS['wpfonts_http_calls'][0]['url'], 'WPFonts_Health drifted from official KEY_STATUS_URL' );
$assert( 'https://app.windfonts.com/data/fonts-list.json' === WPFonts_Catalog::SLIM_URL && 'https://api.windfonts.com/v1/fonts' === WPFonts_Catalog::FONTS_URL, 'WPFonts_Catalog endpoints drifted from official hosts' );

$GLOBALS['wpfonts_http_calls'] = array();
WPFonts_Link::reset_probe_cache();
$probe_res = WPFonts_Link::probe_stylesheet( $cname_cfg );
$assert( 'ok' === $probe_res['status'] && 'windfonts-ibmps' === $probe_res['face'], 'custom_cdn_host probe_stylesheet failed' );
$assert( 1 === count( $GLOBALS['wpfonts_http_calls'] ), 'expected 1 HTTP call in probe_stylesheet' );
$call = $GLOBALS['wpfonts_http_calls'][0];
$assert( 'wp_safe_remote_get' === $call['fn'], 'custom_cdn_host probe MUST use wp_safe_remote_get, got ' . $call['fn'] );
$assert( 0 === $call['args']['redirection'] && true === $call['args']['reject_unsafe_urls'], 'probe_url missing redirection=>0 or reject_unsafe_urls=>true' );

// 4. Browser line-probe UI & JS contract (`auto`/`pro` disabled in Stage 1, zero custom_cdn_host background leak).
$probe_lines = WPFonts_Link::probe_lines();
$by_line     = array();
foreach ( $probe_lines as $pl ) {
	$by_line[ $pl['id'] ] = $pl;
}
$assert( $by_line['cn']['enabled'] && $by_line['hk']['enabled'] && $by_line['en']['enabled'] && $by_line['jp']['enabled'], 'cn/hk/en/jp should be enabled for Stage 1 probe' );
$assert( ! $by_line['auto']['enabled'] && ! $by_line['pro']['enabled'], 'auto/pro must default to enabled=>false in Stage 1 probe' );

$GLOBALS['wpfonts_is_admin']            = true;
$GLOBALS['wpfonts_catalog_fixture']     = array( 'ok' => true, 'fonts' => array( array( 'name' => 'IBM Plex', 'fontFamily' => 'wenfeng-ibmps' ) ), 'page' => 1, 'pageTotal' => 1, 'total' => 1 );
$_GET                                   = array( 'page' => 'wpfonts', 'tab' => 'settings', 'mode' => 'advanced' );
ob_start();
WPFonts_Admin::render();
$admin_html = (string) ob_get_clean();
$assert( false !== strpos( $admin_html, 'id="wpfonts-line-probe-btn"' ) && false !== strpos( $admin_html, '测试各线路延迟' ), 'settings missing line probe button' );
$assert( false !== strpos( $admin_html, 'name="wpfonts_settings[custom_cdn_host]"' ), 'settings missing custom_cdn_host input' );
$assert( false === strpos( $admin_html, 'https://fonts.acme.com/fonts-packages/' ) && false === strpos( $admin_html, '"cssUrl":"https:\/\/fonts.acme.com' ), 'wp-admin catalog leaked background requests to custom_cdn_host' );

$probe_js = (string) file_get_contents( $root . '/assets/js/wpfonts-admin-parts/03-line-probe.js' );
$assert( count( file( $root . '/assets/js/wpfonts-admin-parts/03-line-probe.js' ) ) <= 200, '03-line-probe.js exceeds 200 lines' );
$assert( false !== strpos( $probe_js, '/api/ping' ) && false !== strpos( $probe_js, '/fonts-packages/ibmps/Regular/en/result.css' ) && false === strpos( $probe_js, '/api/css' ), '03-line-probe.js violated 2-step zero-vault probe contract' );

// 5. `pro` crossorigin, 1-RTT absolute `https://` guard, and `wpfonts_async_stylesheet` + `<noscript>`.
$GLOBALS['wpfonts_is_admin']                    = false;
$GLOBALS['fixture_options']['wpfonts_subset_secret'] = 'wf_subset_hmac_secret_2026';
$pro_settings                                   = array(
	'cdn_enabled'      => 1,
	'region'           => 'pro',
	'subset'           => 'zh-common',
	'precision_subset' => 1,
	'cjk_body'         => 'cloud:wenfeng-ibmps',
	'cjk_heading'      => 'cloud:wenfeng-ddjbt',
	'faces'            => array(
		array( 'family' => 'wenfeng-ibmps', 'name' => 'IBM Plex', 'css_face' => 'windfonts-ibmps', 'subset' => 'zh-common' ),
		array( 'family' => 'wenfeng-ddjbt', 'name' => '钉钉进步体', 'css_face' => 'windfonts-ddjbt', 'subset' => 'zh-common' ),
	),
);
$GLOBALS['fixture_options']['wpfonts_settings'] = $pro_settings;

$pro_snip = WPFonts_Link::embed_snippet( 'https://pro.windfonts.com/api/css?family=wenfeng-ibmps&subset=zh-common' );
$assert( false !== strpos( $pro_snip, 'crossorigin="anonymous"' ), 'pro embed_snippet missing crossorigin="anonymous"' );

WPFonts_Embed::reset_hints();
ob_start();
WPFonts_Embed::print_critical_subsets();
$crit_head = (string) ob_get_clean();
$assert( false !== strpos( $crit_head, 'href="https://pro.windfonts.com/subset/ddjbt.woff2?' ), '1-RTT preload must emit absolute https://pro.windfonts.com URL' );
$assert( false !== strpos( $crit_head, "src:url('https://pro.windfonts.com/subset/ddjbt.woff2?" ), '1-RTT inline @font-face must emit absolute https:// URL' );
$assert( ! WPFonts_Embed::is_safe_critical_item( array( 'url' => 'https://pro.windfonts.com/subset/ddjbt.woff2?text=a', 'preload_html' => '<link rel="preload" href="/subset/ddjbt.woff2">', 'face_css' => "@font-face{src:url('/subset/ddjbt.woff2');}" ), $pro_settings ), 'relative critical URL was not blocked by guard' );

$raw_link = '<link rel="stylesheet" id="wpfonts-cdn-css" href="https://pro.windfonts.com/api/css?family=wenfeng-ibmps&amp;subset=zh-common" media="all">' . "\n";
$sync_out = WPFonts_Embed::style_loader_tag( $raw_link, 'wpfonts-cdn', 'https://pro.windfonts.com/api/css?family=wenfeng-ibmps&subset=zh-common', 'all' );
$assert( false !== strpos( $sync_out, 'crossorigin="anonymous"' ) && false === strpos( $sync_out, '<noscript>' ) && false === strpos( $sync_out, 'media="print"' ), 'default wpfonts_async_stylesheet=false should stay synchronous with pro crossorigin' );

$GLOBALS['wpfonts_filters']['wpfonts_async_stylesheet'] = array( static function () { return true; } );
$async_out = WPFonts_Embed::style_loader_tag( $raw_link, 'wpfonts-cdn', 'https://pro.windfonts.com/api/css?family=wenfeng-ibmps&subset=zh-common', 'all' );
$assert( false !== strpos( $async_out, 'media="print"' ) && false !== strpos( $async_out, 'data-wpfonts-async-css="1"' ), 'async stylesheet missing media="print" or data-wpfonts-async-css' );
$assert( false === stripos( $async_out, 'onload=' ), 'CRITICAL CSP violation: async stylesheet emitted inline onload attribute' );
$assert( 1 === preg_match( '/<noscript><link\b/i', $async_out ) && false !== strpos( $async_out, 'rel="stylesheet"' ) && false !== strpos( $async_out, 'crossorigin="anonymous"' ), 'async stylesheet missing <noscript> fallback with crossorigin' );
$assert( isset( $GLOBALS['wpfonts_enqueued_js']['wpfonts-async-css'] ), 'wpfonts-async-css external helper script was not enqueued' );

// 6. Isolated subprocess check: custom_cdn_host probe refuses unsafe fallback when wp_safe_remote_get is missing.
$sub_code = 'define("ABSPATH","' . addslashes( $root ) . '/");'
	. 'function wp_remote_get($u,$a=array()){echo "UNSAFE_CALLED";return array("response"=>array("code"=>200),"body"=>"@font-face{font-family:x;}");}'
	. 'require "' . addslashes( $root ) . '/includes/class-wpfonts-link.php";'
	. '$r=WPFonts_Link::probe_url("https://fonts.acme.com/api/css?family=wenfeng-ibmps&subset=zh-common",array("custom_cdn_host"=>"fonts.acme.com"));'
	. 'echo $r["status"];';
$sub_out  = array();
$sub_rc   = 0;
exec( 'php -r ' . escapeshellarg( $sub_code ) . ' 2>&1', $sub_out, $sub_rc );
$assert( 0 === $sub_rc && 'unchecked' === implode( '', $sub_out ), 'custom_cdn_host probe fell back to unsafe wp_remote_get: ' . implode( ' ', $sub_out ) );

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: Lane M3 multi-region routing, custom CNAME anti-SSRF, browser warm probe, pro crossorigin, 1-RTT https guard, and CSP-safe async stylesheet verified.\n";
