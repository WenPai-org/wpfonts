<?php
/**
 * Offline unit test suite for WPFonts Golden Template rollout (Wave S3-B Lane 2):
 * - Multisite M1 (MultisiteOptionStore, lock tamper guard, hide-subsite-menu, wp_delete_site cleanup)
 * - SuiteRegistrar + D-54 Opt-In Telemetry (UsageBeacon default OFF, zero secrets/PII, white-label suppression)
 * - Standard Demo-Data Fixture Pack (DEMO-STD-2026-21: empty/demo/error/multisite, prod guard, idempotent backup, zero-residue reset)
 * - Declarative .tushuo/wpfonts.json (real DOM selectors + credential masks) & <=500L/320L line budgets.
 *
 * @package WPFonts
 */

$php_issues = array();
set_error_handler(
	static function ( $errno, $errstr, $errfile, $errline ) use ( &$php_issues ) {
		$php_issues[] = sprintf( '[%d] %s (%s:%d)', $errno, $errstr, basename( $errfile ), $errline );
		return true;
	}
);

$root     = dirname( __DIR__ );
$tmp_base = sys_get_temp_dir() . '/wpfonts-golden-tests-' . getmypid();
$content  = $tmp_base . '/wp-content';
$uploads  = $content . '/uploads';
if ( ! is_dir( $uploads ) ) {
	mkdir( $uploads, 0777, true );
}

define( 'ABSPATH', $tmp_base . '/' );
define( 'WP_CONTENT_DIR', $content );
define( 'WP_PLUGIN_DIR', dirname( $root ) );
define( 'WPFONTS_TESTING', true );
define( 'WENPAI_CORE_UNIT_TEST', true );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		private $code;
		private $message;
		private $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}

$GLOBALS['wpf_gt'] = array(
	'blog_options'  => array( 1 => array(), 2 => array() ),
	'site_options'  => array(),
	'transients'    => array(),
	'filters'       => array(),
	'actions'       => array(),
	'crons'         => array(),
	'options_pages' => array(),
	'submenus'      => array(),
	'is_multisite'  => false,
	'is_network'    => false,
	'current_blog'  => 1,
	'blog_stack'    => array(),
	'env_type'      => 'local',
	'uploads_dir'   => $uploads,
	'caps'          => array(
		'manage_options'         => true,
		'manage_network_options' => true,
	),
	'sites'         => array(
		1 => (object) array( 'blog_id' => 1, 'domain' => 'main.invalid', 'path' => '/' ),
		2 => (object) array( 'blog_id' => 2, 'domain' => 'sub.invalid', 'path' => '/' ),
	),
);

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function is_admin() { return true; }
function wp_doing_cron() { return false; }
function wp_get_environment_type() { return (string) $GLOBALS['wpf_gt']['env_type']; }
function is_multisite() { return (bool) $GLOBALS['wpf_gt']['is_multisite']; }
function is_network_admin() { return (bool) $GLOBALS['wpf_gt']['is_network']; }
function get_current_blog_id() { return (int) $GLOBALS['wpf_gt']['current_blog']; }
function get_current_user_id() { return 1; }
function get_site( $blog_id ) { return $GLOBALS['wpf_gt']['sites'][ (int) $blog_id ] ?? null; }
function get_sites( $args = array() ) { unset( $args ); return array_values( $GLOBALS['wpf_gt']['sites'] ); }
function switch_to_blog( $blog_id ) {
	$GLOBALS['wpf_gt']['blog_stack'][] = $GLOBALS['wpf_gt']['current_blog'];
	$GLOBALS['wpf_gt']['current_blog'] = (int) $blog_id;
	if ( ! isset( $GLOBALS['wpf_gt']['blog_options'][ (int) $blog_id ] ) ) {
		$GLOBALS['wpf_gt']['blog_options'][ (int) $blog_id ] = array();
	}
	return true;
}
function restore_current_blog() {
	$prev = array_pop( $GLOBALS['wpf_gt']['blog_stack'] );
	if ( null !== $prev ) {
		$GLOBALS['wpf_gt']['current_blog'] = (int) $prev;
	}
	return true;
}
function get_option( $name, $default = false ) {
	$bid = get_current_blog_id();
	return array_key_exists( $name, $GLOBALS['wpf_gt']['blog_options'][ $bid ] )
		? $GLOBALS['wpf_gt']['blog_options'][ $bid ][ $name ]
		: $default;
}
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$bid   = get_current_blog_id();
	$old   = $GLOBALS['wpf_gt']['blog_options'][ $bid ][ $name ] ?? false;
	$value = apply_filters( 'pre_update_option_' . $name, $value, $old, $name );
	$GLOBALS['wpf_gt']['blog_options'][ $bid ][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	$bid = get_current_blog_id();
	unset( $GLOBALS['wpf_gt']['blog_options'][ $bid ][ $name ] );
	return true;
}
function delete_blog_option( $blog_id, $name ) {
	unset( $GLOBALS['wpf_gt']['blog_options'][ (int) $blog_id ][ $name ] );
	return true;
}
function get_site_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpf_gt']['site_options'] )
		? $GLOBALS['wpf_gt']['site_options'][ $name ]
		: $default;
}
function update_site_option( $name, $value ) {
	$GLOBALS['wpf_gt']['site_options'][ $name ] = $value;
	return true;
}
function delete_site_option( $name ) {
	unset( $GLOBALS['wpf_gt']['site_options'][ $name ] );
	return true;
}
function get_transient( $k ) { return $GLOBALS['wpf_gt']['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { unset( $ttl ); $GLOBALS['wpf_gt']['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['wpf_gt']['transients'][ $k ] ); return true; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['wpf_gt']['caps'][ $cap ] ); }
function is_super_admin() { return ! empty( $GLOBALS['wpf_gt']['caps']['manage_network_options'] ); }
function add_filter( $tag, $cb, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wpf_gt']['filters'][ $tag ][ $priority ][] = array( $cb, $accepted_args );
	return true;
}
function has_action( $tag ) { return ! empty( $GLOBALS['wpf_gt']['actions'][ $tag ] ) ? 10 : false; }
function apply_filters( $tag, $value, ...$args ) {
	if ( empty( $GLOBALS['wpf_gt']['filters'][ $tag ] ) ) {
		return $value;
	}
	$buckets = $GLOBALS['wpf_gt']['filters'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $callbacks ) {
		foreach ( $callbacks as $item ) {
			$call_args = array_merge( array( $value ), $args );
			$value     = call_user_func_array( $item[0], array_slice( $call_args, 0, max( 1, (int) $item[1] ) ) );
		}
	}
	return $value;
}
function add_action( $tag, $cb, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wpf_gt']['actions'][ $tag ][ $priority ][] = array( $cb, $accepted_args );
	return add_filter( $tag, $cb, $priority, $accepted_args );
}
function do_action( $tag, ...$args ) {
	if ( empty( $GLOBALS['wpf_gt']['actions'][ $tag ] ) ) {
		return;
	}
	$buckets = $GLOBALS['wpf_gt']['actions'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $callbacks ) {
		foreach ( $callbacks as $item ) {
			call_user_func_array( $item[0], array_slice( $args, 0, max( 0, (int) $item[1] ) ) );
		}
	}
}
function register_activation_hook( $file, $cb ) { unset( $file, $cb ); }
function register_deactivation_hook( $file, $cb ) { unset( $file, $cb ); }
function register_setting( $g, $n, $a = array() ) { unset( $g, $n, $a ); }
function settings_fields( $g ) { echo '<input type="hidden" name="option_page" value="' . esc_attr( $g ) . '">'; }
function wp_next_scheduled( $hook ) { return $GLOBALS['wpf_gt']['crons'][ $hook ] ?? false; }
function wp_schedule_event( $ts, $recurrence, $hook ) { $GLOBALS['wpf_gt']['crons'][ $hook ] = compact( 'ts', 'recurrence' ); return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['wpf_gt']['crons'][ $hook ] ); return 1; }
function home_url( $path = '' ) { return 'http://cn-demo.invalid/' . ltrim( (string) $path, '/' ); }
function admin_url( $p = '' ) { return 'http://cn-demo.invalid/wp-admin/' . ltrim( (string) $p, '/' ); }
function network_admin_url( $p = '' ) { return 'http://cn-demo.invalid/wp-admin/network/' . ltrim( (string) $p, '/' ); }
function plugins_url( $p = '', $plugin = '' ) { unset( $plugin ); return 'http://cn-demo.invalid/wp-content/plugins/wpfonts/' . ltrim( (string) $p, '/' ); }
function plugin_dir_path( $f ) { return rtrim( dirname( (string) $f ), '/\\' ) . '/'; }
function plugin_dir_url( $f ) { unset( $f ); return 'http://cn-demo.invalid/wp-content/plugins/wpfonts/'; }
function plugin_basename( $f ) { unset( $f ); return 'wpfonts/wpfonts.php'; }
function path_join( $base, $path ) { return rtrim( (string) $base, '/\\' ) . '/' . ltrim( (string) $path, '/\\' ); }
function wp_upload_dir() {
	return array(
		'basedir' => $GLOBALS['wpf_gt']['uploads_dir'],
		'baseurl' => 'http://cn-demo.invalid/wp-content/uploads',
		'error'   => false,
	);
}
function wp_salt( $scheme = 'auth' ) { return 'wpfonts-unit-salt-' . $scheme; }
function get_locale() { return 'zh_CN'; }
function determine_locale() { return 'zh_CN'; }
function load_plugin_textdomain( $d, $f = false, $p = '' ) { unset( $d, $f, $p ); return true; }
function get_bloginfo( $show = '' ) { return 'version' === $show ? '6.8' : '示例站点'; }
function __( $text, $domain = null ) { unset( $domain ); return (string) $text; }
function _x( $text, $ctx, $domain = null ) { unset( $ctx, $domain ); return (string) $text; }
function esc_html__( $text, $domain = null ) { unset( $domain ); return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text, $domain = null ) { unset( $domain ); return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return (string) $url; }
function esc_url_raw( $url ) { return (string) $url; }
function sanitize_key( $v ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_html_class( $v ) { return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $v ); }
function absint( $v ) { return abs( (int) $v ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', (string) $p ); }
function trailingslashit( $p ) { return rtrim( (string) $p, '/\\' ) . '/'; }
function untrailingslashit( $p ) { return rtrim( (string) $p, '/\\' ); }
function wp_unslash( $v ) { return $v; }
function checked( $c, $cur = true, $echo = true ) { $r = (string) $c === (string) $cur ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
function selected( $s, $cur = true, $echo = true ) { $r = (string) $s === (string) $cur ? ' selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; }
function disabled( $d, $cur = true, $echo = true ) { $r = (string) $d === (string) $cur ? ' disabled="disabled"' : ''; if ( $echo ) { echo $r; } return $r; }
function add_query_arg( $args, $url = '' ) { if ( is_string( $args ) ) { return (string) $url; } $sep = false === strpos( (string) $url, '?' ) ? '?' : '&'; return $url . $sep . http_build_query( $args ); }
function add_options_page( $t, $l, $c, $s, $cb ) { unset( $cb ); $GLOBALS['wpf_gt']['options_pages'][ $s ] = compact( 't', 'l', 'c', 's' ); return 'settings_page_' . $s; }
function add_submenu_page( $p, $t, $l, $c, $s, $cb = null ) { unset( $cb ); $GLOBALS['wpf_gt']['submenus'][ $s ] = compact( 'p', 't', 'l', 'c', 's' ); return $p . '_page_' . $s; }
function wp_create_nonce( $action = -1 ) { return 'nonce_' . sanitize_key( (string) $action ); }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	unset( $referer );
	$o = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	if ( $display ) { echo $o; }
	return $o;
}
function check_admin_referer( $action = -1 ) { unset( $action ); return true; }
function wp_safe_redirect( $url ) { $GLOBALS['wpf_gt']['last_redirect'] = $url; return true; }
function wp_json_encode( $data, $options = 0 ) { return json_encode( $data, $options ); }
function wp_parse_args( $a, $d = array() ) { return is_array( $a ) ? array_merge( $d, $a ) : $d; }
function wp_kses( $s, $a = array() ) { unset( $a ); return (string) $s; }
function wp_kses_post( $d ) { return (string) $d; }
function wp_kses_allowed_html( $c = '' ) { unset( $c ); return array(); }

require_once $root . '/wpfonts.php';
do_action( 'plugins_loaded' );

$passed = 0;
$failed = 0;
$assert = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		return;
	}
	++$failed;
	echo "[FAIL] {$label}\n";
};

// === 1. SuiteRegistrar + D-54 Opt-In Telemetry ===
$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( 'wpfonts' );
$assert( null !== $beacon, 'GT1.1 SuiteRegistrar attaches UsageBeacon for wpfonts' );
$assert( false === WPFonts_Telemetry::is_opted_in(), 'GT1.2 telemetry_opt_in defaults strictly to false' );
$assert( false === $beacon->can_send(), 'GT1.3 UsageBeacon::can_send() is false when default OFF' );
$assert( false === wp_next_scheduled( 'wenpai_core_usage_beacon_wpfonts' ), 'GT1.4 Weekly cron unscheduled when default OFF' );

$diag = apply_filters( 'wenpai_site_diagnostics', array() );
$assert( isset( $diag['wpfonts']['multisite']['profile'] ) && 'M1' === $diag['wpfonts']['multisite']['profile'], 'GT1.5 Diagnostics includes multisite profile M1' );

WPFonts_Telemetry::set_opt_in( true );
$assert( true === WPFonts_Telemetry::is_opted_in(), 'GT1.6 set_opt_in(true) persists opt-in' );
$assert( false !== wp_next_scheduled( 'wenpai_core_usage_beacon_wpfonts' ), 'GT1.7 Weekly cron scheduled after opt-in' );
update_option( 'wpfonts_api_key', 'wf_secret_live_99999999' );
$payload_json = (string) json_encode( $beacon->build_payload() );
$assert( false === strpos( $payload_json, 'cn-demo.invalid' ) && false === strpos( $payload_json, 'wf_secret_live' ), 'GT1.8 UsageBeacon payload leaks zero domain or secrets' );

WPFonts_Telemetry::set_opt_in( false );
$assert( false === wp_next_scheduled( 'wenpai_core_usage_beacon_wpfonts' ), 'GT1.9 Opting out clears scheduled cron' );

// === 2. Multisite M1 Governance, Tamper Guard, Menu Hide & Cleanup ===
$GLOBALS['wpf_gt']['is_multisite'] = true;
$GLOBALS['wpf_gt']['is_network']   = true;
WPFonts_Multisite_Store::save_network_values(
	array(
		'cdn_enabled'      => 1,
		'region'           => 'hk',
		'subset'           => 'zh-common',
		'family'           => 'wenfeng-ibmps',
		'conditional_load' => 1,
		'api_key'          => 'wf_net_shared_key_888888',
	),
	true
);
WPFonts_Multisite_Store::set_locked_keys( array( 'cdn_enabled', 'region', 'api_key' ) );

$GLOBALS['wpf_gt']['is_network']   = false;
$GLOBALS['wpf_gt']['current_blog'] = 2;
update_option(
	'wpfonts_settings',
	array(
		'cdn_enabled' => 0,
		'region'      => 'en',
		'subset'      => 'full',
	)
);
update_option( 'wpfonts_api_key', 'wf_tampered_sub_key_1111' );
$eff = WPFonts_Settings::get();
$assert( 1 === $eff['cdn_enabled'] && 'hk' === $eff['region'], 'GT2.1 Server-side lock blocks subsite overwrite of locked cdn_enabled & region' );
$assert( 'full' === $eff['subset'], 'GT2.2 Unlocked subset permits subsite override' );
$assert( 'wf_net_shared_key_888888' === WPFonts_Settings::api_key(), 'GT2.3 Locked api_key resolves strictly to network secret' );
$assert( 'network_locked' === WPFonts_Multisite_UI::field_provenance( 'region' ), 'GT2.4 Locked key provenance is network_locked' );
$assert( 'site_override' === WPFonts_Multisite_UI::field_provenance( 'subset' ), 'GT2.5 Overridden key provenance is site_override' );

$GLOBALS['wpf_gt']['is_network'] = true;
$ms_ui = new WPFonts_Multisite_UI();
ob_start();
$ms_ui->render_network_page();
$net_html = (string) ob_get_clean();
$assert( false !== strpos( $net_html, 'data-wenpai-ms-scope="network"' ), 'GT2.6 Network page renders multisite_scope_banner (network)' );
$assert( false !== strpos( $net_html, 'data-wenpai-ms-hide-menu="1"' ), 'GT2.7 Network page renders network_hide_subsite_menu_row' );
$assert( false !== strpos( $net_html, 'data-wenpai-ms-lock-key="region"' ), 'GT2.8 Network page renders inline network_lock_toggle' );
$assert( false !== strpos( $net_html, '文派多站点' ) && false === strpos( $net_html, '文派' . '站群' ), 'GT2.9 Network page uses canonical WenPai Multisite brand term' );

WPFonts_Multisite_Store::set_subsite_menu_hidden( true );
$GLOBALS['wpf_gt']['is_network']                     = false;
$GLOBALS['wpf_gt']['caps']['manage_network_options'] = false;
$assert( true === WPFonts_Multisite_Store::should_hide_menu_for_current_site(), 'GT2.10 should_hide_menu_for_current_site() is true for subsite admin' );
$GLOBALS['wpf_gt']['options_pages'] = array();
WPFonts_Admin::register_menu();
$assert( empty( $GLOBALS['wpf_gt']['options_pages'] ), 'GT2.11 Subsite menu hidden when hide-subsite-menu policy is ON' );
$GLOBALS['wpf_gt']['caps']['manage_network_options'] = true;
$assert( false === WPFonts_Multisite_Store::should_hide_menu_for_current_site(), 'GT2.12 Super Admin retains menu visibility' );
WPFonts_Multisite_Store::set_subsite_menu_hidden( false );

do_action( 'wp_delete_site', (object) array( 'blog_id' => 2 ) );
$assert( ! isset( $GLOBALS['wpf_gt']['blog_options'][2]['wpfonts_settings'] ) && ! isset( $GLOBALS['wpf_gt']['blog_options'][2]['wpfonts_api_key'] ), 'GT2.13 wp_delete_site cleans deleted subsite options' );

// === 3. DemoFixtures (DEMO-STD-2026-21) ===
$GLOBALS['wpf_gt']['is_multisite'] = false;
$GLOBALS['wpf_gt']['current_blog'] = 1;
$GLOBALS['wpf_gt']['blog_options'] = array(
	1 => array(
		'wpfonts_settings' => array_merge(
			WPFonts_Settings::defaults(),
			array(
				'cdn_enabled' => 1,
				'region'      => 'jp',
				'family'      => 'wenfeng-orig-888',
			)
		),
		'wpfonts_api_key'  => 'wf_orig_key_88888888',
	),
	2 => array(),
);
$GLOBALS['wpf_gt']['site_options'] = array();

$GLOBALS['wpf_gt']['env_type'] = 'production';
$prod_err                      = WPFonts_Demo_Fixtures::seed( 'demo', false );
$assert( empty( $prod_err['ok'] ) && 'production_refused' === ( $prod_err['code'] ?? '' ), 'GT3.1 DemoFixtures::seed refuses production without --allow-prod' );
$prod_ok = WPFonts_Demo_Fixtures::seed( 'demo', true );
$assert( ! empty( $prod_ok['ok'] ) && 'demo' === $prod_ok['state'], 'GT3.2 DemoFixtures::seed allows production with --allow-prod' );
$GLOBALS['wpf_gt']['env_type'] = 'local';

$err_res = WPFonts_Demo_Fixtures::seed( 'error' );
$assert( ! empty( $err_res['ok'] ) && 'error' === $err_res['state'], 'GT3.3 DemoFixtures::seed(error) activates error state' );
$assert( false !== get_transient( 'wpfonts_subset_breaker' ), 'GT3.4 Error state opens precision subset circuit breaker offline' );
$bkp = get_option( WPFonts_Demo_Fixtures::BACKUP_OPTION );
$assert( 'wenfeng-orig-888' === ( $bkp['site']['wpfonts_settings']['value']['family'] ?? '' ), 'GT3.5 Second seed preserves initial backup snapshot idempotently' );

$GLOBALS['wpf_gt']['is_multisite'] = true;
$ms_res                            = WPFonts_Demo_Fixtures::seed( 'multisite' );
$assert( ! empty( $ms_res['ok'] ) && 'multisite' === $ms_res['state'], 'GT3.6 DemoFixtures::seed(multisite) seeds network defaults & locks' );
$assert( in_array( 'region', WPFonts_Multisite_Store::get_locked_keys(), true ), 'GT3.7 Multisite fixture locks region' );

$rst = WPFonts_Demo_Fixtures::reset();
$st  = WPFonts_Demo_Fixtures::status();
$assert( ! empty( $rst['ok'] ) && false === $st['active'] && false === $st['has_backup'], 'GT3.8 DemoFixtures::reset clears active status and backup' );
$GLOBALS['wpf_gt']['is_multisite'] = false;
$restored                          = get_option( 'wpfonts_settings' );
$assert( 'wenfeng-orig-888' === ( $restored['family'] ?? '' ) && 'jp' === ( $restored['region'] ?? '' ) && 'wf_orig_key_88888888' === get_option( 'wpfonts_api_key' ), 'GT3.9 DemoFixtures::reset restores exact pre-demo settings & key' );
$leftovers = array_filter(
	array_keys( $GLOBALS['wpf_gt']['blog_options'][1] ),
	static function ( $k ) {
		return 0 === strpos( (string) $k, '_wpfonts_demo_' );
	}
);
$assert( empty( $leftovers ), 'GT3.10 Zero _wpfonts_demo_* keys remain after reset' );

// === 4. Declarative .tushuo/wpfonts.json, Selectors & Line Budgets ===
$recipe_file = $root . '/.tushuo/wpfonts.json';
$assert( is_file( $recipe_file ), 'GT4.1 .tushuo/wpfonts.json exists' );
$recipe = json_decode( (string) file_get_contents( $recipe_file ), true );
$assert( is_array( $recipe ) && 'tutorial' === ( $recipe['preset'] ?? '' ) && 4 === count( $recipe['shots'] ?? array() ), 'GT4.2 .tushuo/wpfonts.json defines 4 tutorial shots' );

WPFonts_Demo_Fixtures::seed( 'demo' );
$render_screen = static function ( $tab, $mode = 'simple', $section = '' ) {
	$_GET['tab']     = $tab;
	$_GET['mode']    = $mode;
	$_GET['section'] = $section;
	ob_start();
	WPFonts_Admin::render();
	return (string) ob_get_clean();
};
$ov_html   = $render_screen( 'overview' );
$set_html  = $render_screen( 'settings', 'advanced' );
$pkg_html  = $render_screen( 'tools', 'simple', 'packages' );
$help_html = $render_screen( 'help' );
WPFonts_Demo_Fixtures::reset();

$assert( false !== strpos( $ov_html, 'id="wpfonts-overview-status"' ), 'GT4.3 Overview tab matches tushuo selector #wpfonts-overview-status' );
$assert( false !== strpos( $set_html, 'id="wpfonts-cdn-t"' ) && false !== strpos( $set_html, 'id="wpfonts-line-probe"' ) && false !== strpos( $set_html, 'id="wpfonts-catalog-field"' ) && false !== strpos( $set_html, 'id="wpfonts-precision-subset-field"' ), 'GT4.4 Advanced settings tab matches all 4 tushuo selectors' );
$assert( false !== strpos( $pkg_html, 'id="wpfonts-install-zone"' ) && false !== strpos( $pkg_html, 'id="wpfonts-install-form"' ), 'GT4.5 Packages tab matches tushuo selectors' );
$assert( false !== strpos( $help_html, 'data-wenpai-telemetry-card="1"' ) && false !== strpos( $help_html, 'id="wpfonts-affiliated-synergy"' ), 'GT4.6 Help tab renders D-54 telemetry card and synergy selector' );

$masks = array_column( $recipe['shots'][1]['masks'] ?? array(), 'sel' );
$assert( in_array( '#wpfonts-api-key', $masks, true ) && in_array( '#wpfonts-subset-secret', $masks, true ) && in_array( '#wpfonts-custom-cdn-host', $masks, true ), 'GT4.7 .tushuo/wpfonts.json masks API key, subset secret, and custom CDN host' );
$assert( false !== strpos( (string) file_get_contents( $root . '/.distignore' ), '.tushuo' ), 'GT4.8 .distignore excludes .tushuo' );

foreach (
	array(
		'wpfonts.php'                                        => 500,
		'uninstall.php'                                      => 500,
		'includes/class-wpfonts-admin.php'                   => 250,
		'includes/class-wpfonts-multisite-store.php'         => 500,
		'includes/class-wpfonts-telemetry.php'               => 500,
		'includes/admin/class-wpfonts-multisite-ui.php'      => 500,
		'includes/admin/trait-wpfonts-admin-shell.php'       => 350,
		'includes/admin/trait-wpfonts-admin-hooks.php'       => 500,
		'includes/admin/trait-wpfonts-admin-notices-cjk.php' => 500,
		'includes/settings/trait-wpfonts-settings-read.php'  => 500,
		'includes/demo/class-wpfonts-demo-catalog.php'       => 320,
		'includes/demo/class-wpfonts-demo-fixtures.php'      => 320,
		'includes/demo/class-wpfonts-demo-cli.php'           => 320,
	) as $rel => $cap
) {
	$n = count( file( $root . '/' . $rel ) ?: array() );
	$assert( $n <= $cap, "GT4.9 {$rel} <= {$cap}L (actual {$n}L)" );
}
$assert( empty( $php_issues ), 'GT4.10 Zero PHP warnings/notices: ' . implode( '; ', $php_issues ) );

@rmdir( $uploads );
@rmdir( $content );
@rmdir( $tmp_base );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
