<?php
/**
 * Unit tests for Google Fonts domestic mirror acceleration (WPFonts_Google_Fonts).
 *
 * Covers:
 * - Settings defaults, sanitization, invalid fallback, and simple/advanced preservation
 * - `style_loader_src` rewriting across all 4 mirrors and strict host-boundary safety
 * - `wp_resource_hints` rewriting (strings, bare hostnames, array entries, deduplication)
 * - Safe HTML output buffer rewriting (`<link>`, `<style>` `@import`/`url()`, prose & JSON untouched)
 * - Scope filtering (`both`, `frontend`, `admin`) and non-HTML request bypasses
 * - `wpfonts_google_fonts_accel_active` filter override
 * - `WPFonts_Ecosystem` (`windfonts_cloud`) and `WENPAI_OFFLINE_MODE` offline guards
 * - `wpcy_service_status` reporting when active vs disabled
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly.\n" );
	exit( 1 );
}

$root = dirname( __DIR__ );

define( 'ABSPATH', $root . '/' );
define( 'WP_PLUGIN_DIR', dirname( $root ) );
define( 'WPFONTS_VERSION', '1.3.0' );
define( 'WPFONTS_BASENAME', 'wpfonts/wpfonts.php' );
define( 'WPFONTS_DIR_URL', 'https://example.test/wp-content/plugins/wpfonts/' );
define( 'WPFONTS_DIR_PATH', $root . '/' );

$GLOBALS['wpfonts_gf_options']    = array();
$GLOBALS['wpfonts_gf_filters']    = array();
$GLOBALS['wpfonts_gf_actions']    = array();
$GLOBALS['wpfonts_gf_is_admin']   = false;
$GLOBALS['wpfonts_gf_doing_ajax'] = false;
$GLOBALS['wpfonts_gf_doing_cron'] = false;
$GLOBALS['wpfonts_gf_is_feed']    = false;
$GLOBALS['wpfonts_gf_is_json']    = false;
$GLOBALS['wp_version']            = '7.2';

/**
 * Minimal WP_Error stub for EcoServiceGuard tests.
 */
class WP_Error {
	/** @var string */
	private $code;
	/** @var string */
	private $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Optional error data.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}

	/** @return string */
	public function get_error_code() {
		return $this->code;
	}

	/** @return string */
	public function get_error_message() {
		return $this->message;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ) {
	return ( $thing instanceof WP_Error );
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['wpfonts_gf_filters'][ $hook ][] = array(
		'callback' => $callback,
		'priority' => (int) $priority,
		'args'     => (int) $args,
	);
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['wpfonts_gf_actions'][ $hook ][] = array(
		'callback' => $callback,
		'priority' => (int) $priority,
		'args'     => (int) $args,
	);
}

function has_action( $hook ) {
	return ! empty( $GLOBALS['wpfonts_gf_actions'][ $hook ] ) ? 10 : false;
}

function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['wpfonts_gf_filters'][ $hook ] ) ) {
		return $value;
	}
	foreach ( $GLOBALS['wpfonts_gf_filters'][ $hook ] as $entry ) {
		$value = call_user_func_array( $entry['callback'], array_merge( array( $value ), $args ) );
	}
	return $value;
}

function __( $text, $domain = 'default' ) {
	unset( $domain );
	return (string) $text;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpfonts_gf_options'] ) ? $GLOBALS['wpfonts_gf_options'][ $name ] : $default;
}

function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['wpfonts_gf_options'][ $name ] = $value;
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['wpfonts_gf_options'][ $name ] );
	return true;
}

function is_admin() {
	return ! empty( $GLOBALS['wpfonts_gf_is_admin'] );
}

function wp_doing_ajax() {
	return ! empty( $GLOBALS['wpfonts_gf_doing_ajax'] );
}

function wp_doing_cron() {
	return ! empty( $GLOBALS['wpfonts_gf_doing_cron'] );
}

function is_feed() {
	return ! empty( $GLOBALS['wpfonts_gf_is_feed'] );
}

function wp_is_json_request() {
	return ! empty( $GLOBALS['wpfonts_gf_is_json'] );
}

function sanitize_key( $raw ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $raw ) );
}

function sanitize_text_field( $str ) {
	return trim( strip_tags( (string) $str ) );
}

function esc_url_raw( $url ) {
	return filter_var( (string) $url, FILTER_SANITIZE_URL );
}

function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}

function add_query_arg( $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}

require_once $root . '/includes/class-wpfonts-ecosystem.php';
require_once $root . '/includes/class-wpfonts-link.php';
require_once $root . '/includes/class-wpfonts-settings.php';
require_once $root . '/includes/class-wpfonts-google-fonts.php';
require_once $root . '/includes/class-wpfonts-packages.php';
require_once $root . '/includes/class-wpfonts-schema.php';
require_once $root . '/includes/class-wpfonts-admin.php';

WPFonts_Google_Fonts::init();

$failures = array();
$checks   = 0;
$assert   = static function ( $cond, $msg ) use ( &$failures, &$checks ) {
	++$checks;
	if ( ! $cond ) {
		$failures[] = $msg;
	}
};

// 1. Hook registration priorities.
$assert( ! empty( $GLOBALS['wpfonts_gf_filters']['style_loader_src'] ) && 999 === $GLOBALS['wpfonts_gf_filters']['style_loader_src'][0]['priority'], 'style_loader_src must register at priority 999.' );
$assert( ! empty( $GLOBALS['wpfonts_gf_filters']['wp_resource_hints'] ) && 999 === $GLOBALS['wpfonts_gf_filters']['wp_resource_hints'][0]['priority'], 'wp_resource_hints must register at priority 999.' );
$assert( ! empty( $GLOBALS['wpfonts_gf_actions']['template_redirect'] ), 'template_redirect buffer action must register.' );
$assert( ! empty( $GLOBALS['wpfonts_gf_actions']['admin_init'] ), 'admin_init buffer action must register.' );

// 2. Schema, defaults, and sanitization.
$defaults = WPFonts_Settings::defaults();
$assert( 1 === $defaults['google_fonts_accel'], 'google_fonts_accel must default to 1.' );
$assert( 'admincdn' === $defaults['google_fonts_mirror'], 'google_fonts_mirror must default to admincdn.' );
$assert( 'both' === $defaults['google_fonts_scope'], 'google_fonts_scope must default to both.' );

$schema_fields = WPFonts_Schema::fields();
$assert( isset( $schema_fields['google_fonts_accel'], $schema_fields['google_fonts_mirror'], $schema_fields['google_fonts_scope'] ), 'WPFonts_Schema missing Google Fonts fields.' );
$assert( 'toggle' === $schema_fields['google_fonts_accel']['type'] && 1 === $schema_fields['google_fonts_accel']['default'], 'google_fonts_accel schema mismatch.' );
$assert( 'select' === $schema_fields['google_fonts_mirror']['type'] && 'admincdn' === $schema_fields['google_fonts_mirror']['default'], 'google_fonts_mirror schema mismatch.' );
$assert( 'select' === $schema_fields['google_fonts_scope']['type'] && 'both' === $schema_fields['google_fonts_scope']['default'], 'google_fonts_scope schema mismatch.' );

$sanitized_adv = WPFonts_Settings::sanitize(
	array(
		'surface'             => 'advanced',
		'cdn_enabled'         => '0',
		'google_fonts_accel'  => '1',
		'google_fonts_mirror' => 'wenpai',
		'google_fonts_scope'  => 'frontend',
	)
);
$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ] = $sanitized_adv;
$assert( 1 === $sanitized_adv['google_fonts_accel'] && 'wenpai' === $sanitized_adv['google_fonts_mirror'] && 'frontend' === $sanitized_adv['google_fonts_scope'], 'advanced form sanitize failed for valid Google Fonts values.' );

// Simple-mode save preserves advanced scope while allowing mirror/toggle changes.
$sanitized_simple = WPFonts_Settings::sanitize(
	array(
		'surface'             => 'simple',
		'cdn_enabled'         => '0',
		'google_fonts_accel'  => '1',
		'google_fonts_mirror' => 'feibisi',
	)
);
$assert( 'feibisi' === $sanitized_simple['google_fonts_mirror'] && 'frontend' === $sanitized_simple['google_fonts_scope'], 'simple save must preserve advanced google_fonts_scope.' );

// Invalid enum values sanitize back to safe defaults; explicit 0 disables acceleration.
$sanitized_bad = WPFonts_Settings::sanitize(
	array(
		'surface'             => 'advanced',
		'google_fonts_accel'  => '0',
		'google_fonts_mirror' => 'evil.example',
		'google_fonts_scope'  => 'everywhere',
	)
);
$assert( 0 === $sanitized_bad['google_fonts_accel'] && 'admincdn' === $sanitized_bad['google_fonts_mirror'] && 'both' === $sanitized_bad['google_fonts_scope'], 'invalid Google Fonts mirror/scope must fall back to defaults.' );

// 3. style_loader_src rewriting across all 4 mirrors + host boundary safety.
$mirror_expectations = array(
	'admincdn'      => array( 'googlefonts.admincdn.com', 'gstatic.admincdn.com' ),
	'wenpai'        => array( 'googlefonts.wenpai.com.cn', 'gstatic.wenpai.com.cn' ),
	'feibisi'       => array( 'googlefonts.feibisi.com.cn', 'gstatic.feibisi.com.cn' ),
	'googleapis_cn' => array( 'fonts.googleapis.cn', 'fonts.gstatic.cn' ),
);
foreach ( $mirror_expectations as $mirror_id => $hosts ) {
	$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ] = array(
		'google_fonts_accel'  => 1,
		'google_fonts_mirror' => $mirror_id,
		'google_fonts_scope'  => 'both',
	);
	$css_src = WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap', 'elementor-fonts' );
	$assert( 'https://' . $hosts[0] . '/css2?family=Inter:wght@400;600&display=swap' === $css_src, "style_loader_src failed for mirror {$mirror_id}." );

	$proto_rel = WPFonts_Google_Fonts::filter_style_src( '//fonts.googleapis.com/css?family=Roboto:400,700', 'avada-fonts' );
	$assert( '//' . $hosts[0] . '/css?family=Roboto:400,700' === $proto_rel, "protocol-relative URL failed for mirror {$mirror_id}." );

	$gstatic_src = WPFonts_Google_Fonts::rewrite_url( 'https://fonts.gstatic.com/s/inter/v18/abc.woff2' );
	$assert( 'https://' . $hosts[1] . '/s/inter/v18/abc.woff2' === $gstatic_src, "gstatic host rewrite failed for mirror {$mirror_id}." );
}

// Lookalike/unrelated hosts stay untouched.
$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ] = array( 'google_fonts_accel' => 1, 'google_fonts_mirror' => 'admincdn', 'google_fonts_scope' => 'both' );
$assert( 'https://fonts.googleapis.com.evil.test/css2' === WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com.evil.test/css2' ), 'lookalike suffix host must not be rewritten.' );
$assert( 'https://myfonts.googleapis.com/css2' === WPFonts_Google_Fonts::filter_style_src( 'https://myfonts.googleapis.com/css2' ), 'lookalike prefix host must not be rewritten.' );
$assert( 'https://cn.windfonts.com/api/css?family=wenfeng-ibmps' === WPFonts_Google_Fonts::filter_style_src( 'https://cn.windfonts.com/api/css?family=wenfeng-ibmps' ), 'WindFonts URL must remain untouched.' );

// 4. wp_resource_hints rewriting & deduplication.
$hints = WPFonts_Google_Fonts::filter_resource_hints(
	array(
		'https://fonts.googleapis.com',
		'https://googlefonts.admincdn.com',
		'fonts.gstatic.com',
		array(
			'href'        => 'https://fonts.gstatic.com',
			'crossorigin' => 'anonymous',
		),
		'https://cdn.example.com',
	),
	'preconnect'
);
$assert( 4 === count( $hints ), 'wp_resource_hints should deduplicate rewritten mirror origin.' );
$assert( 'https://googlefonts.admincdn.com' === $hints[0], 'string googleapis resource hint not rewritten.' );
$assert( 'gstatic.admincdn.com' === $hints[1], 'bare gstatic hostname hint not rewritten.' );
$assert( is_array( $hints[2] ) && 'https://gstatic.admincdn.com' === $hints[2]['href'] && 'anonymous' === $hints[2]['crossorigin'], 'array gstatic preconnect hint lost crossorigin or href rewrite.' );
$assert( 'https://cdn.example.com' === $hints[3], 'unrelated hint must remain intact.' );

// 5. Safe HTML output buffer rewriting (<link>, inline <style> @import / url, prose & JSON guards).
$sample_html = '<!doctype html><html><head>'
	. '<link rel="preconnect" href="https://fonts.googleapis.com">'
	. '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
	. '<link rel="stylesheet" id="divi-fonts" href="https://fonts.googleapis.com/css2?family=Lato:wght@400;700&display=swap">'
	. '<style id="kadence-inline">@import url("https://fonts.googleapis.com/css?family=Open+Sans:400"); @font-face{src:url(https://fonts.gstatic.com/s/opensans/v40/x.woff2) format("woff2");}</style>'
	. '</head><body><p>Reference URL: https://fonts.googleapis.com/css2?family=Lato</p></body></html>';

$rewritten_html = WPFonts_Google_Fonts::buffer_callback( $sample_html );
$assert( false !== strpos( $rewritten_html, 'href="https://googlefonts.admincdn.com"' ), 'HTML preconnect googleapis link not rewritten.' );
$assert( false !== strpos( $rewritten_html, 'href="https://gstatic.admincdn.com" crossorigin' ), 'HTML preconnect gstatic link not rewritten.' );
$assert( false !== strpos( $rewritten_html, 'href="https://googlefonts.admincdn.com/css2?family=Lato:wght@400;700&display=swap"' ), 'HTML stylesheet link not rewritten.' );
$assert( false !== strpos( $rewritten_html, '@import url("https://googlefonts.admincdn.com/css?family=Open+Sans:400")' ), 'Inline <style> @import not rewritten.' );
$assert( false !== strpos( $rewritten_html, 'url(https://gstatic.admincdn.com/s/opensans/v40/x.woff2)' ), 'Inline <style> gstatic url() not rewritten.' );
$assert( false !== strpos( $rewritten_html, '<p>Reference URL: https://fonts.googleapis.com/css2?family=Lato</p>' ), 'Plain article prose outside <link>/<style> must remain untouched.' );

// JSON payloads are never mangled.
$json_body = '{"stylesheet":"<link href=\"https://fonts.googleapis.com/css2?family=Inter\">"}';
$assert( $json_body === WPFonts_Google_Fonts::buffer_callback( $json_body ), 'JSON payload must not be rewritten by buffer callback.' );

// 6. Scope filtering (frontend / admin / both) and non-HTML request bypasses.
$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ] = array( 'google_fonts_accel' => 1, 'google_fonts_mirror' => 'admincdn', 'google_fonts_scope' => 'frontend' );
$GLOBALS['wpfonts_gf_is_admin']                            = true;
$assert( 'https://fonts.googleapis.com/css2?family=Inter' === WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com/css2?family=Inter' ), 'frontend-only scope must not rewrite in admin.' );
$GLOBALS['wpfonts_gf_is_admin'] = false;
$assert( 'https://googlefonts.admincdn.com/css2?family=Inter' === WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com/css2?family=Inter' ), 'frontend-only scope must rewrite on frontend.' );

$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ]['google_fonts_scope'] = 'admin';
$assert( 'https://fonts.googleapis.com/css2?family=Inter' === WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com/css2?family=Inter' ), 'admin-only scope must not rewrite on frontend.' );
$GLOBALS['wpfonts_gf_is_admin'] = true;
$assert( 'https://googlefonts.admincdn.com/css2?family=Inter' === WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com/css2?family=Inter' ), 'admin-only scope must rewrite in admin.' );

// Non-HTML admin pages, AJAX, cron, feed, and JSON skip buffering.
$GLOBALS['pagenow'] = 'admin-post.php';
$assert( false === WPFonts_Google_Fonts::should_buffer( true ), 'admin-post.php must skip output buffering.' );
$GLOBALS['pagenow'] = 'options-general.php';
$assert( true === WPFonts_Google_Fonts::should_buffer( true ), 'options-general.php should allow output buffering.' );
$GLOBALS['wpfonts_gf_doing_ajax'] = true;
$assert( false === WPFonts_Google_Fonts::should_buffer( false ), 'AJAX requests must skip buffering.' );
$GLOBALS['wpfonts_gf_doing_ajax'] = false;
$GLOBALS['wpfonts_gf_doing_cron'] = true;
$assert( false === WPFonts_Google_Fonts::should_buffer( false ), 'Cron requests must skip buffering.' );
$GLOBALS['wpfonts_gf_doing_cron'] = false;
$GLOBALS['wpfonts_gf_is_feed']    = true;
$assert( false === WPFonts_Google_Fonts::should_buffer( false ), 'Feed requests must skip buffering.' );
$GLOBALS['wpfonts_gf_is_feed']    = false;
$GLOBALS['wpfonts_gf_is_json']    = true;
$assert( false === WPFonts_Google_Fonts::should_buffer( false ), 'JSON requests must skip buffering.' );
$GLOBALS['wpfonts_gf_is_json']    = false;

// 7. Ecosystem governance (`windfonts_cloud`) + filter hook (`wpfonts_google_fonts_accel_active`) + WENPAI_OFFLINE_MODE.
$GLOBALS['wpfonts_gf_is_admin']                            = false;
$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ] = array( 'google_fonts_accel' => 1, 'google_fonts_mirror' => 'admincdn', 'google_fonts_scope' => 'both' );

$guard = WPFonts_Ecosystem::guard();
$guard->set_service_enabled( 'windfonts_cloud', false );
$assert( false === WPFonts_Google_Fonts::is_enabled(), 'disabling windfonts_cloud must disable Google Fonts acceleration.' );
$assert( 'https://fonts.googleapis.com/css2?family=Inter' === WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com/css2?family=Inter' ), 'style_loader_src must no-op when windfonts_cloud is disabled.' );
$assert( $sample_html === WPFonts_Google_Fonts::buffer_callback( $sample_html ), 'HTML buffer must no-op when windfonts_cloud is disabled.' );
$guard->set_service_enabled( 'windfonts_cloud', true );
$assert( true === WPFonts_Google_Fonts::is_enabled(), 're-enabling windfonts_cloud must restore Google Fonts acceleration.' );

// Subprocess verification of WENPAI_OFFLINE_MODE constant.
$offline_cmd = escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg(
	'define("ABSPATH", "' . addslashes( $root ) . '/");'
	. 'define("WENPAI_OFFLINE_MODE", true);'
	. 'require "' . addslashes( $root ) . '/includes/class-wpfonts-google-fonts.php";'
	. 'echo WPFonts_Google_Fonts::is_enabled(array("google_fonts_accel"=>1)) ? "ON" : "OFF";'
);
$offline_out = trim( (string) shell_exec( $offline_cmd ) );
$assert( 'OFF' === $offline_out, 'WENPAI_OFFLINE_MODE must hard-disable Google Fonts acceleration.' );

// Filter override wpfonts_google_fonts_accel_active -> false.
add_filter(
	'wpfonts_google_fonts_accel_active',
	static function () {
		return false;
	}
);
$assert( false === WPFonts_Google_Fonts::is_enabled(), 'wpfonts_google_fonts_accel_active filter returning false must disable acceleration.' );
$assert( 'https://fonts.googleapis.com/css2?family=Inter' === WPFonts_Google_Fonts::filter_style_src( 'https://fonts.googleapis.com/css2?family=Inter' ), 'filter_style_src must respect wpfonts_google_fonts_accel_active=false.' );
$GLOBALS['wpfonts_gf_filters']['wpfonts_google_fonts_accel_active'] = array();

// 8. wpcy_service_status reflects Google Fonts acceleration even when Chinese cloud fonts = 0.
$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ] = array(
	'cdn_enabled'         => 0,
	'google_fonts_accel'  => 1,
	'google_fonts_mirror' => 'wenpai',
	'google_fonts_scope'  => 'both',
);
$svc = WPFonts_Admin::filter_wpcy_service_status( array(), array() );
$assert( 'ok' === $svc['wpfonts']['state'] && '已接管' === $svc['wpfonts']['pill'], 'wpcy_service_status should report 已接管 pill when CDN is off and accel is on.' );
$assert(
	'Google fonts 加速已开启 · 文风云未开启（所选节点 中国大陆（cn.windfonts.com）） · 已启用字体 0 款（系统字体）' === $svc['wpfonts']['summary'],
	'wpcy_service_status summary must match exact copy without mirror domain parenthetical.'
);
$assert( false === strpos( $svc['wpfonts']['summary'], 'googlefonts.wenpai.com.cn' ), 'wpcy_service_status summary must omit mirror domain parenthetical.' );

$GLOBALS['wpfonts_gf_options'][ WPFonts_Settings::OPTION ]['google_fonts_accel'] = 0;
$svc_off = WPFonts_Admin::filter_wpcy_service_status( array(), array() );
$assert( '系统字体' === $svc_off['wpfonts']['pill'] && false === strpos( $svc_off['wpfonts']['summary'], 'Google fonts 加速已开启' ), 'wpcy_service_status must fall back to 系统字体 when Google Fonts accel is off.' );

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

printf( "PASS: Google Fonts domestic mirror acceleration verified (%d assertions).\n", $checks );
