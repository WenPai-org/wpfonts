<?php
/**
 * WPCY 4.0 L0 suite filter hooks (`wpcy_service_status`, `wenpai_plugin_display`, `wenpai_site_diagnostics`).
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly.\n" );
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPFONTS_VERSION', '1.3.0' );
define( 'WPFONTS_BASENAME', 'wpfonts/wpfonts.php' );
define( 'WPFONTS_DIR_URL', 'https://example.test/wp-content/plugins/wpfonts/' );
define( 'WPFONTS_DIR_PATH', dirname( __DIR__ ) . '/' );

$GLOBALS['wpfonts_options'] = array();
$GLOBALS['wpfonts_filters'] = array();
$GLOBALS['wpfonts_actions'] = array();
$GLOBALS['wp_version']      = '6.8.1';

/**
 * @param string $hook Hook.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $accepted_args Args.
 * @return void
 */
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $priority, $accepted_args );
	$GLOBALS['wpfonts_actions'][ $hook ][] = $callback;
}

/**
 * @param string $hook Hook.
 * @return bool|int
 */
function has_action( $hook ) {
	return ! empty( $GLOBALS['wpfonts_actions'][ $hook ] ) ? 10 : false;
}

/**
 * @param string $hook Hook.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $accepted_args Args.
 * @return void
 */
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $priority, $accepted_args );
	$GLOBALS['wpfonts_filters'][ $hook ][] = $callback;
}

/**
 * @param string $hook Hook.
 * @param mixed  $value Value.
 * @param mixed  ...$args Extra args.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['wpfonts_filters'][ $hook ] ) ) {
		return $value;
	}
	foreach ( $GLOBALS['wpfonts_filters'][ $hook ] as $cb ) {
		$value = call_user_func_array( $cb, array_merge( array( $value ), $args ) );
	}
	return $value;
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
	unset( $domain );
	return $text;
}

/**
 * @param string $raw Key.
 * @return string
 */
function sanitize_key( $raw ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $raw ) );
}

/**
 * @param string $str String.
 * @return string
 */
function sanitize_text_field( $str ) {
	return trim( strip_tags( (string) $str ) );
}

/**
 * @param string $url URL.
 * @return string
 */
function esc_url_raw( $url ) {
	return filter_var( (string) $url, FILTER_SANITIZE_URL );
}

/**
 * @param string $path Path.
 * @return string
 */
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}

/**
 * @param array  $args Query args.
 * @param string $url  Base URL.
 * @return string
 */
function add_query_arg( $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}

/**
 * @param string $name Option.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpfonts_options'] ) ? $GLOBALS['wpfonts_options'][ $name ] : $default;
}

require dirname( __DIR__ ) . '/includes/class-wpfonts-link.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-settings.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-google-fonts.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-packages.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-admin.php';

$failures = array();
$assert   = static function ( $condition, $message ) use ( &$failures ) {
	if ( ! $condition ) {
		$failures[] = $message;
	}
};

$assert( isset( $GLOBALS['wpfonts_filters']['wpcy_service_status'] ), 'wpcy_service_status filter was not registered' );
$assert( isset( $GLOBALS['wpfonts_filters']['wenpai_site_diagnostics'] ), 'wenpai_site_diagnostics filter was not registered' );
$assert( isset( $GLOBALS['wpfonts_filters']['wenpai_admin_ui_site_diagnostics'] ), 'wenpai_admin_ui_site_diagnostics filter was not registered' );

// 1. Default state: CDN off, 0 local packages, Google Fonts accel on by default.
$status_default = apply_filters( 'wpcy_service_status', array( 'compliance' => array( 'state' => 'ok' ) ), array() );
$assert( isset( $status_default['compliance'] ), 'existing status entries were clobbered' );
$assert( isset( $status_default['windfonts'] ), 'windfonts status entry missing' );
$assert( isset( $status_default['wpfonts'] ), 'wpfonts status alias entry missing' );
$assert( $status_default['wpfonts'] === $status_default['windfonts'], 'wpfonts and windfonts service status entries drifted' );
$assert( '已接管' === $status_default['windfonts']['pill'], 'default pill mismatch when Google Fonts accel is on' );
$assert( 'ok' === $status_default['windfonts']['state'], 'default state mismatch' );
$assert(
	'Google fonts 加速已开启 · 文风云未开启（所选节点 中国大陆（cn.windfonts.com）） · 已启用字体 0 款（系统字体）' === $status_default['windfonts']['summary'],
	'default summary must match exact Google fonts status copy'
);
$assert( false === strpos( $status_default['windfonts']['summary'], 'googlefonts.admincdn.com' ), 'default summary must omit admincdn mirror host' );
$assert( false !== strpos( $status_default['windfonts']['summary'], 'cn.windfonts.com' ), 'default summary missing node' );
$assert( false !== strpos( $status_default['windfonts']['summary'], '0 款' ), 'default summary missing 0 count' );
$assert( 'https://example.test/wp-admin/options-general.php?page=wpfonts' === $status_default['windfonts']['action_url'], 'action_url mismatch' );

// 1b. Explicitly disabling Google Fonts accel falls back to pure system-font pill.
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array(
	'cdn_enabled'        => 0,
	'google_fonts_accel' => 0,
);
$status_no_gf = apply_filters( 'wpcy_service_status', array(), array() );
$assert( '系统字体' === $status_no_gf['windfonts']['pill'], 'pill should fall back to 系统字体 when Google Fonts accel is off' );
$assert( false === strpos( $status_no_gf['windfonts']['summary'], 'Google fonts 加速已开启' ), 'summary must omit Google Fonts accel when disabled' );
$GLOBALS['wpfonts_options'] = array();

// 2. CDN on, HK node, 2 confirmed cloud faces + 1 enabled package = 3 active fonts.
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array(
	'cdn_enabled' => 1,
	'region'      => 'hk',
	'subset'      => 'zh-common',
	'faces'       => array(
		array(
			'family'   => 'wenfeng-ibmps',
			'name'     => 'IBM Plex',
			'css_face' => 'windfonts-ibmps',
			'subset'   => 'zh-common',
		),
		array(
			'family'   => 'wenfeng-xwwkb',
			'name'     => '霞鹜文楷 Bright',
			'css_face' => 'windfonts-xwwkb',
			'subset'   => 'zh-common',
		),
	),
);
$GLOBALS['wpfonts_options']['wpfonts_packages'] = array(
	array(
		'id'      => 'wenfeng-xzt',
		'name'    => '文风·玄宗体',
		'family'  => 'wenfeng-xzt',
		'enabled' => 1,
	),
	array(
		'id'      => 'wenfeng-paused',
		'name'    => '停用包',
		'family'  => 'wenfeng-paused',
		'enabled' => 0,
	),
);
$status_active = apply_filters( 'wpcy_service_status', array(), array() );
$assert( '文风云已开启' === $status_active['windfonts']['pill'], 'active CDN pill mismatch' );
$assert( 'ok' === $status_active['windfonts']['state'], 'active CDN state mismatch' );
$assert( false !== strpos( $status_active['windfonts']['summary'], '中国香港（hk.windfonts.com）' ), 'active CDN summary missing HK node' );
$assert( false !== strpos( $status_active['windfonts']['summary'], '3 款' ), 'active CDN summary did not sum cloud + enabled package fonts' );
$assert( false !== strpos( $status_active['windfonts']['summary'], ' · Google fonts 加速已开启' ), 'active CDN summary missing consistent Google fonts suffix' );

// 3. CDN on, JP node, 0 faces selected yet -> warn state.
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array(
	'cdn_enabled' => 1,
	'region'      => 'jp',
	'subset'      => 'zh-common',
	'faces'       => array(),
);
$GLOBALS['wpfonts_options']['wpfonts_packages'] = array();
$status_incomplete = apply_filters( 'wpcy_service_status', array(), array() );
$assert( 'warn' === $status_incomplete['windfonts']['state'], 'incomplete CDN should report warn state' );
$assert( 'warn' === $status_incomplete['wpfonts']['state'], 'incomplete CDN wpfonts alias should report warn state' );
$assert( false !== strpos( $status_incomplete['windfonts']['summary'], '日本（jp.windfonts.com）' ), 'JP node label missing from summary' );

// 4. L0 wenpai_site_diagnostics: default system-font state -> info.
$GLOBALS['wpfonts_options'] = array();
$diag_default               = apply_filters( 'wenpai_site_diagnostics', array( 'wpsss' => array( 'slug' => 'wpsss' ) ) );
$assert( isset( $diag_default['wpsss'] ), 'existing diagnostics entries were clobbered' );
$assert( isset( $diag_default['wpfonts'] ), 'wpfonts diagnostics entry missing' );
$assert( 'wpfonts' === $diag_default['wpfonts']['slug'], 'diagnostics slug mismatch' );
$assert( '文派字库' === $diag_default['wpfonts']['name'], 'diagnostics default name mismatch' );
$assert( '文派字库' === $diag_default['wpfonts']['label'], 'diagnostics default label mismatch' );
$assert( 'WPFonts' === $diag_default['wpfonts']['plugin_name'], 'diagnostics default plugin_name mismatch' );
$assert( WPFONTS_VERSION === $diag_default['wpfonts']['version'], 'diagnostics version mismatch' );
$assert( 'info' === $diag_default['wpfonts']['status'], 'default diagnostics status should be info' );
$assert( is_array( $diag_default['wpfonts']['items'] ) && count( $diag_default['wpfonts']['items'] ) === 6, 'diagnostics should return 6 structured items' );

$diag_alias = apply_filters( 'wenpai_admin_ui_site_diagnostics', array() );
$assert( isset( $diag_alias['wpfonts'] ) && $diag_alias['wpfonts']['version'] === WPFONTS_VERSION, 'wenpai_admin_ui_site_diagnostics alias failed' );

// 5. L0 wenpai_site_diagnostics: active CDN + precision subset + WPSSS offload + zero secrets leaked.
$secret_api    = 'wf_live_SUPER_SECRET_API_TOKEN_987654';
$secret_subset = 'hmac_SUPER_SECRET_SUBSET_KEY_123456';
$custom_domain = 'private-fonts.internal-corp.example';

$GLOBALS['wpfonts_options']['wpfonts_api_key']       = $secret_api;
$GLOBALS['wpfonts_options']['wpfonts_subset_secret'] = $secret_subset;
$GLOBALS['wpfonts_options']['wpfonts_settings']      = array(
	'cdn_enabled'      => 1,
	'region'           => 'hk',
	'custom_cdn_host'  => $custom_domain,
	'subset'           => 'zh-common',
	'precision_subset' => 1,
	'faces'            => array(
		array(
			'family'   => 'wenfeng-ibmps',
			'name'     => 'IBM Plex',
			'css_face' => 'windfonts-ibmps',
			'subset'   => 'zh-common',
		),
	),
);
$GLOBALS['wpfonts_options']['wpfonts_packages'] = array(
	array(
		'id'      => 'wenfeng-xzt',
		'name'    => '文风·玄宗体',
		'family'  => 'wenfeng-xzt',
		'enabled' => 1,
	),
);
add_action( 'wpfonts_package_installed', static function () {} );

$diag_active = apply_filters( 'wenpai_site_diagnostics', array() );
$entry       = $diag_active['wpfonts'];
$assert( 'ok' === $entry['status'], 'active diagnostics status should be ok' );
$items_by_key = array();
foreach ( $entry['items'] as $item ) {
	$items_by_key[ $item['key'] ] = $item['value'];
}
$assert( false !== strpos( $items_by_key['font_source'], '自定义域名' ), 'custom CDN mode not reflected in font_source' );
$assert( false !== strpos( $items_by_key['active_fonts'], '2 款' ), 'active_fonts should sum cloud + package fonts' );
$assert( false !== strpos( $items_by_key['subset_preload'], '精细子集' ), 'precision subset should be reflected in subset_preload' );
$assert( false !== strpos( $items_by_key['wpsss_offload'], '已联动' ), 'WPSSS offload linkage should be detected when hook is active' );
$assert( 'WP 6.8.1 / PHP ' . PHP_VERSION === $items_by_key['runtime'], 'runtime item should report WP and PHP version' );

$serialized = json_encode( $diag_active, JSON_UNESCAPED_UNICODE );
$assert( false === strpos( $serialized, $secret_api ), 'API key leaked into wenpai_site_diagnostics' );
$assert( false === strpos( $serialized, $secret_subset ), 'subset secret leaked into wenpai_site_diagnostics' );
$assert( false === strpos( $serialized, $custom_domain ), 'private custom CDN host leaked into wenpai_site_diagnostics' );
$assert( false === strpos( $serialized, WPFONTS_DIR_PATH ), 'raw plugin filesystem path leaked into wenpai_site_diagnostics' );
$assert( false === strpos( $serialized, ABSPATH ), 'raw ABSPATH leaked into wenpai_site_diagnostics' );

// 6. L0 wenpai_site_diagnostics: warning state when CDN enabled with 0 cloud faces.
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array(
	'cdn_enabled' => 1,
	'region'      => 'jp',
	'faces'       => array(),
);
$GLOBALS['wpfonts_options']['wpfonts_packages'] = array();
$diag_warn                                      = apply_filters( 'wenpai_site_diagnostics', array() );
$assert( 'warn' === $diag_warn['wpfonts']['status'], 'CDN enabled without cloud faces should report warn status' );

// 7. L0 wenpai_plugin_display white-label contract (diagnostics + shell_args).
add_filter(
	'wenpai_plugin_display',
	static function ( $display, $slug ) {
		if ( 'wpfonts' === $slug ) {
			$display['brand']      = '云帆';
			$display['whitelabel'] = true;
			$display['hide_links'] = true;
		}
		return $display;
	},
	10,
	2
);
$diag_wl = apply_filters( 'wenpai_site_diagnostics', array() );
$assert( '云帆字库' === $diag_wl['wpfonts']['name'], 'white-label diagnostics name mismatch' );
$assert( '云帆字库' === $diag_wl['wpfonts']['label'], 'white-label diagnostics label mismatch' );
$assert( '云帆字库' === $diag_wl['wpfonts']['plugin_name'], 'white-label diagnostics should not leak WPFonts' );
$wl_serialized = json_encode( $diag_wl['wpfonts'], JSON_UNESCAPED_UNICODE );
$assert( false === strpos( $wl_serialized, '文派' ), 'white-label diagnostics leaked 文派 brand' );
$assert( false === strpos( $wl_serialized, 'WPFonts' ), 'white-label diagnostics leaked WPFonts name' );

$shell_ref = new ReflectionMethod( 'WPFonts_Admin', 'shell_args' );
$shell_ref->setAccessible( true );
$shell_wl = $shell_ref->invoke( null, 'overview' );
$assert( '云帆字库' === $shell_wl['name'], 'white-label shell name mismatch' );
$assert( '' === $shell_wl['feedback_url'], 'white-label hide_links must clear default feedback_url' );
$assert( '' === $shell_wl['doc_url'], 'white-label hide_links must clear default doc_url' );
$assert( false === strpos( $shell_wl['version'], 'WPFonts' ), 'white-label shell version must not leak WPFonts' );

// White-label brand already ending with 字库 should not duplicate suffix.
$GLOBALS['wpfonts_filters']['wenpai_plugin_display'] = array(
	static function ( $display ) {
		$display['brand']      = '云帆字库';
		$display['whitelabel'] = true;
		return $display;
	},
);
$diag_wl_dup = apply_filters( 'wenpai_site_diagnostics', array() );
$assert( '云帆字库' === $diag_wl_dup['wpfonts']['name'], 'white-label brand ending with 字库 must not duplicate suffix' );

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: WPCY 4.0 L0 suite hooks (wpcy_service_status, wenpai_site_diagnostics, wenpai_plugin_display) verified with zero secrets leaked.\n";
