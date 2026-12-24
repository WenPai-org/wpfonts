<?php
/**
 * Phase 1.5 Lane 3 unit tests for WPFonts v2 admin UI integration:
 * 1. Locale `zh_CN` + `wenfeng-syhtcjk` single-line suggestion (never on `zh_TW`/`zh_HK`/`ja`, non-destructive).
 * 2. Advanced-only `conditional_load` and `precision_subset` switches (simple mode stays clean).
 * 3. `subset_secret` password input: zero plaintext/partial echo in HTML, empty-keep, clear, and invalid rejection.
 * 4. Circuit breaker status prompt, standalone reset form (no nested `<form>`), capability + nonce enforcement.
 * 5. Uninstall cleanup and <= 350-line file budget on touched/new files.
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

$GLOBALS['fixture_options']    = array();
$GLOBALS['wpfonts_transients'] = array();
$GLOBALS['wpfonts_locale']     = 'zh_CN';
$GLOBALS['wpfonts_can_manage'] = true;
$GLOBALS['wpfonts_valid_nonce'] = '';
$GLOBALS['wpfonts_redirect']   = '';

class WPFonts_Test_Exit extends Exception {}

require __DIR__ . '/render-fixtures/stubs.php';

function determine_locale() { return $GLOBALS['wpfonts_locale']; }
function get_locale() { return $GLOBALS['wpfonts_locale']; }
function get_current_user_id() { return 1; }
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
function register_setting( $group, $name, $args = array() ) {
	unset( $group, $name, $args );
}
function check_admin_referer( $action = -1 ) {
	if ( (string) $action !== $GLOBALS['wpfonts_valid_nonce'] ) {
		throw new WPFonts_Test_Exit( 'bad_nonce:' . $action );
	}
	return 1;
}
function wp_safe_redirect( $location ) {
	$GLOBALS['wpfonts_redirect'] = (string) $location;
	throw new WPFonts_Test_Exit( 'redirect' );
}
function esc_url_raw( $url ) {
	return trim( (string) $url );
}

require $root . '/lib/wenpai-admin-ui/php/load.php';
require $root . '/includes/class-wpfonts-link.php';
require $root . '/includes/class-wpfonts-health.php';
require $root . '/includes/class-wpfonts-settings.php';
require $root . '/includes/class-wpfonts-google-fonts.php';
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

$render_settings_html = static function ( $mode = 'advanced', $extra_get = array() ) {
	$GLOBALS['wpfonts_catalog_fixture'] = array(
		'ok'        => true,
		'fonts'     => array(
			array( 'name' => '思源黑体 CJK', 'fontFamily' => 'wenfeng-syhtcjk' ),
			array( 'name' => '思源黑体 CN', 'fontFamily' => 'wenfeng-syhtcn' ),
		),
		'page'      => 1,
		'pageTotal' => 1,
		'total'     => 2,
	);
	$_GET = array_merge(
		array(
			'page' => 'wpfonts',
			'tab'  => 'settings',
			'mode' => $mode,
		),
		$extra_get
	);
	ob_start();
	WPFonts_Admin::render();
	return (string) ob_get_clean();
};

// 1. Locale `zh_CN` + `wenfeng-syhtcjk` suggestion vs `zh_TW` / `zh_HK` / `ja` / `en_US`.
$GLOBALS['fixture_options'] = array(
	'wpfonts_settings' => array(
		'cdn_enabled' => 1,
		'region'      => 'cn',
		'subset'      => 'zh-common',
		'family'      => 'wenfeng-syhtcjk',
	),
);
$GLOBALS['wpfonts_locale'] = 'zh_CN';
$cn_adv_html               = $render_settings_html( 'advanced' );
$cn_sim_html               = $render_settings_html( 'simple' );
$tip_copy                  = '当前站点为简体中文，切换为思源黑体 CN（wenfeng-syhtcn）可减少约 60% 字体流量';
$assert( false !== strpos( $cn_adv_html, 'id="wpfonts-locale-tip"' ) && false !== strpos( $cn_adv_html, $tip_copy ), 'zh_CN + wenfeng-syhtcjk missing locale tip in advanced mode' );
$assert( false !== strpos( $cn_sim_html, 'id="wpfonts-locale-tip"' ) && false !== strpos( $cn_sim_html, $tip_copy ), 'zh_CN + wenfeng-syhtcjk missing locale tip in simple mode' );

foreach ( array( 'zh_TW', 'zh_HK', 'ja', 'ja_JP', 'en_US' ) as $non_cn_locale ) {
	$GLOBALS['wpfonts_locale'] = $non_cn_locale;
	$other_html                = $render_settings_html( 'advanced' );
	$assert( false === strpos( $other_html, 'id="wpfonts-locale-tip"' ) && false === strpos( $other_html, $tip_copy ), "{$non_cn_locale} must never show syhtcn suggestion" );
}

// Non-destructive save: saving without `switch_syhtcn` keeps `wenfeng-syhtcjk` untouched.
$GLOBALS['wpfonts_locale'] = 'zh_CN';
$saved_keep = WPFonts_Settings::sanitize(
	array(
		'surface'     => 'simple',
		'cdn_enabled' => '1',
		'family'      => 'wenfeng-syhtcjk',
	)
);
$GLOBALS['fixture_options']['wpfonts_settings'] = $saved_keep;
$assert( 'wenfeng-syhtcjk' === $saved_keep['family'], 'ordinary save mutated user family choice' );

// Explicit quick-switch (`switch_syhtcn = 1`) swaps `wenfeng-syhtcjk` -> `wenfeng-syhtcn`.
$GLOBALS['fixture_options']['wpfonts_settings']['cjk_fallback'] = 'cloud:wenfeng-syhtcjk';
$saved_switched = WPFonts_Settings::sanitize(
	array(
		'surface'       => 'simple',
		'cdn_enabled'   => '1',
		'family'        => 'wenfeng-syhtcjk',
		'switch_syhtcn' => '1',
	)
);
$GLOBALS['fixture_options']['wpfonts_settings'] = $saved_switched;
$assert( 'wenfeng-syhtcn' === $saved_switched['family'], 'explicit switch_syhtcn did not switch family to wenfeng-syhtcn' );
$assert( 'cloud:wenfeng-syhtcn' === $saved_switched['cjk_fallback'], 'explicit switch_syhtcn did not switch cjk_fallback to cloud:wenfeng-syhtcn' );
$after_switch_html = $render_settings_html( 'advanced' );
$assert( false === strpos( $after_switch_html, 'id="wpfonts-locale-tip"' ), 'locale tip should disappear once switched to wenfeng-syhtcn' );

// 2. Simple mode stays uncluttered; advanced mode saves `conditional_load` & `precision_subset`.
foreach ( array( 'conditional_load', 'precision_subset', 'subset_secret' ) as $adv_key ) {
	$assert( false === strpos( $cn_sim_html, 'wpfonts_settings[' . $adv_key . ']' ), "simple mode must not render {$adv_key}" );
	$assert( false !== strpos( $cn_adv_html, 'wpfonts_settings[' . $adv_key . ']' ), "advanced mode missing {$adv_key}" );
}

// Hidden secret block when `precision_subset` is off.
$assert( false !== strpos( $cn_adv_html, 'id="wpfonts-subset-secret-wrap" data-wenpai-depends-on="wpfonts_settings[precision_subset]" data-wenpai-depends-value="1" hidden inert data-wenpai-dep-hidden>' ), 'subset_secret block must stay hidden when precision_subset is off' );

// 3. Save switches + `subset_secret` and verify zero plaintext echo in HTML.
$raw_secret = 'wpfonts_test_placeholder_000000'; // gitleaks:allow
$sanitized  = WPFonts_Settings::sanitize(
	array(
		'surface'          => 'advanced',
		'cdn_enabled'      => '1',
		'region'           => 'hk',
		'subset'           => 'zh-common',
		'family'           => 'wenfeng-syhtcn',
		'conditional_load' => '1',
		'precision_subset' => '1',
		'subset_secret'    => $raw_secret,
	)
);
$GLOBALS['fixture_options']['wpfonts_settings'] = $sanitized;
$assert( 1 === $sanitized['conditional_load'] && 1 === $sanitized['precision_subset'], 'switches failed to sanitize to 1' );
$assert( ! array_key_exists( 'subset_secret', $sanitized ), 'subset_secret must not be stored inside public wpfonts_settings option' );
$assert( $raw_secret === WPFonts_Settings::subset_secret() && WPFonts_Settings::has_subset_secret(), 'subset_secret option was not persisted' );

// Simple-mode save preserves advanced toggles and stored secret.
$simple_roundtrip = WPFonts_Settings::sanitize(
	array(
		'surface'     => 'simple',
		'cdn_enabled' => '1',
		'family'      => 'wenfeng-syhtcn',
	)
);
$GLOBALS['fixture_options']['wpfonts_settings'] = $simple_roundtrip;
$assert( 1 === $simple_roundtrip['conditional_load'] && 1 === $simple_roundtrip['precision_subset'], 'simple mode save wiped advanced v2 toggles' );

$keyed_html = $render_settings_html( 'advanced' );
$assert( false === strpos( $keyed_html, $raw_secret ), 'CRITICAL: plaintext subset_secret leaked into rendered HTML' );
$assert( false === strpos( $keyed_html, substr( $raw_secret, -6 ) ), 'partial subset_secret suffix leaked into rendered HTML' );
$assert( false !== strpos( $keyed_html, 'id="wpfonts-subset-secret" name="wpfonts_settings[subset_secret]" value=""' ), 'subset_secret password input value attribute must be empty' );
$assert( false !== strpos( $keyed_html, '已配置，留空保持不变' ), 'configured subset_secret hint missing' );
$assert( false !== strpos( $keyed_html, 'name="wpfonts_settings[clear_subset_secret]"' ), 'clear_subset_secret checkbox missing' );
$assert( false === strpos( $keyed_html, 'id="wpfonts-subset-secret-wrap" data-wenpai-depends-on="wpfonts_settings[precision_subset]" data-wenpai-depends-value="1" hidden' ), 'subset_secret block should expand when precision_subset is enabled' );

// Empty submit keeps secret; malformed submit rejects without clobbering; clear checkbox removes secret.
WPFonts_Settings::sanitize( array( 'surface' => 'advanced', 'cdn_enabled' => '1', 'conditional_load' => '0', 'precision_subset' => 'invalid', 'subset_secret' => '' ) );
$assert( $raw_secret === WPFonts_Settings::subset_secret(), 'blank subset_secret submit wiped stored secret' );

$bad_try = WPFonts_Settings::sanitize( array( 'surface' => 'advanced', 'cdn_enabled' => '1', 'conditional_load' => 'invalid', 'precision_subset' => '2', 'subset_secret' => 'short' ) );
$assert( 0 === $bad_try['conditional_load'] && 0 === $bad_try['precision_subset'], 'non-1 toggle values must sanitize to 0' );
$assert( $raw_secret === WPFonts_Settings::subset_secret() && 'subset_rejected' === WPFonts_Settings::pull_note(), 'invalid subset_secret did not record subset_rejected note or clobbered valid secret' );

WPFonts_Settings::sanitize( array( 'surface' => 'advanced', 'cdn_enabled' => '1', 'clear_subset_secret' => '1' ) );
$assert( ! WPFonts_Settings::has_subset_secret() && '' === WPFonts_Settings::subset_secret(), 'clear_subset_secret did not delete stored secret' );

// 4. Circuit breaker prompt, non-nested form, and nonce-verified recovery.
$assert( false === strpos( $keyed_html, 'id="wpfonts-breaker-tip"' ), 'breaker tip must stay hidden when breaker is closed' );
WPFonts_Precision_Subset::trip_breaker( 180 );
$assert( WPFonts_Precision_Subset::is_breaker_open(), 'trip_breaker did not open breaker' );
$tripped_html = $render_settings_html( 'advanced' );
$assert( false !== strpos( $tripped_html, 'id="wpfonts-breaker-tip"' ) && false !== strpos( $tripped_html, '恢复尝试' ), 'tripped breaker prompt or recovery button missing' );
$assert( false !== strpos( $tripped_html, 'id="wpfonts-reset-breaker-form"' ), 'standalone reset-breaker form missing' );
$main_close  = strpos( $tripped_html, '</form>' );
$reset_open  = strpos( $tripped_html, '<form id="wpfonts-reset-breaker-form"' );
$assert( false !== $main_close && false !== $reset_open && $reset_open > $main_close, 'reset-breaker form must not be nested inside options.php form' );

// Invalid nonce must reject without resetting breaker.
$GLOBALS['wpfonts_valid_nonce'] = 'wrong_nonce';
$nonce_blocked                  = false;
try {
	WPFonts_Admin::reset_breaker();
} catch ( WPFonts_Test_Exit $e ) {
	$nonce_blocked = ( 0 === strpos( $e->getMessage(), 'bad_nonce:' ) );
}
$assert( $nonce_blocked && WPFonts_Precision_Subset::is_breaker_open(), 'reset_breaker allowed request without valid nonce' );

// Valid nonce clears breaker and redirects back to advanced settings.
$GLOBALS['wpfonts_valid_nonce'] = 'wpfonts_reset_breaker';
$redirected                     = false;
try {
	WPFonts_Admin::reset_breaker();
} catch ( WPFonts_Test_Exit $e ) {
	$redirected = ( 'redirect' === $e->getMessage() );
}
$assert( $redirected && ! WPFonts_Precision_Subset::is_breaker_open(), 'reset_breaker with valid nonce did not clear circuit breaker' );
$assert( false !== strpos( $GLOBALS['wpfonts_redirect'], 'wpfonts_breaker=reset' ), 'reset_breaker redirect missing confirmation query arg' );

// 5. Uninstall completeness & strict <= 350-line budget across touched/new files.
$uninstall_src = (string) file_get_contents( $root . '/uninstall.php' );
$assert( false !== strpos( $uninstall_src, "'wpfonts_subset_secret'" ) && false !== strpos( $uninstall_src, "'wpfonts_subset_breaker'" ), 'uninstall.php missing v2 option/transient cleanup' );

$budget_files = array(
	'includes/class-wpfonts-admin.php',
	'includes/admin/trait-wpfonts-admin-shell.php',
	'includes/admin/trait-wpfonts-admin-tools.php',
	'includes/admin/trait-wpfonts-admin-v2-fields.php',
	'includes/class-wpfonts-schema.php',
	'includes/settings/trait-wpfonts-schema-strings.php',
	'includes/settings/trait-wpfonts-settings-faces.php',
	'includes/settings/trait-wpfonts-settings-sanitize.php',
	'includes/cjk/trait-wpfonts-cjk-locale.php',
	'includes/link/trait-wpfonts-link-allowlist.php',
	'assets/css/wpfonts-admin.css',
	'assets/js/wpfonts-admin-parts/01-utils-and-glyphs.js',
	'scripts/build-candidate.py',
	'tests/render-fixtures.php',
	'tests/admin-v2-settings.php',
);
foreach ( $budget_files as $rel ) {
	$lines = count( file( $root . '/' . $rel ) );
	$assert( $lines <= 350, "{$rel} exceeds 350-line limit ({$lines}L)" );
}

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: admin-v2-settings verified locale zh_CN syhtcn tip, advanced switches, zero-echo subset_secret, breaker reset, and <=350L file budget.\n";
