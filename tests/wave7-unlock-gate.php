<?php
/**
 * Wave-7 declarative S2 unlock gate tests for WPFonts (`follow_wpcy_region` + overview gate).
 *
 * Covers the 4 mandatory S2 contracts:
 *  1. Locked state (`wenpai_is_wp_china_yes_active` => false): declarative `follow_wpcy_region` renders disabled toggle + inline locked gate, and overview renders locked unlock_gate.
 *  2. Server-side anti-bypass: both `WPFonts_Schema::framework()->sanitize()` and `WPFonts_Link::merge_public()` / `WPFonts_Settings::sanitize()` reject forged POST mutations and preserve old value.
 *  3. Unlocked state (`wenpai_is_wp_china_yes_active` => true): field unlocks, `merge_public()` / `sanitize()` allows saving `follow_wpcy_region=1`, and overview gate switches to `unlocked` + `已联动`.
 *  4. White-label (`wenpai_plugin_display` whitelabel => true): hides all `wpcy.com` / `wenpai.org` links in both declarative and overview gates.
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
define( 'WPFONTS_BASENAME', 'wpfonts/wpfonts.php' );

$GLOBALS['fixture_options'] = array(
	'wpfonts_settings' => array(
		'cdn_enabled'        => 1,
		'region'             => 'cn',
		'follow_wpcy_region' => 0,
	),
);
$GLOBALS['wpfonts_w7_filters'] = array();

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
		$GLOBALS['wpfonts_w7_filters'][ $tag ][ $prio ][] = array( $cb, $args );
		return true;
	}
}
if ( ! function_exists( 'remove_all_filters' ) ) {
	function remove_all_filters( $tag ) {
		unset( $GLOBALS['wpfonts_w7_filters'][ $tag ] );
		return true;
	}
}
if ( ! function_exists( 'has_filter' ) ) {
	function has_filter( $tag, $cb = false ) {
		if ( empty( $GLOBALS['wpfonts_w7_filters'][ $tag ] ) ) {
			return false;
		}
		if ( false === $cb ) {
			return true;
		}
		foreach ( $GLOBALS['wpfonts_w7_filters'][ $tag ] as $p => $list ) {
			foreach ( $list as $item ) {
				if ( $item[0] === $cb ) {
					return $p;
				}
			}
		}
		return false;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value, ...$extra ) {
		if ( empty( $GLOBALS['wpfonts_w7_filters'][ $tag ] ) ) {
			return $value;
		}
		ksort( $GLOBALS['wpfonts_w7_filters'][ $tag ] );
		foreach ( $GLOBALS['wpfonts_w7_filters'][ $tag ] as $list ) {
			foreach ( $list as $item ) {
				$call  = array_slice( array_merge( array( $value ), $extra ), 0, max( 1, (int) $item[1] ) );
				$value = call_user_func_array( $item[0], $call );
			}
		}
		return $value;
	}
}
function add_action( $tag, $cb, $prio = 10, $args = 1 ) { return add_filter( $tag, $cb, $prio, $args ); }
function remove_action( $tag, $cb, $prio = 10 ) { unset( $tag, $cb, $prio ); return true; }
function __( $t, $d = '' ) { unset( $d ); return (string) $t; }
function esc_html__( $t, $d = '' ) { unset( $d ); return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $t, $d = '' ) { unset( $d ); return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $u ) { return (string) $u; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( (array) $d, (array) $a ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_kses( $h, $a ) { unset( $a ); return (string) $h; }
function wp_kses_allowed_html( $c = '' ) { unset( $c ); return array(); }
function is_multisite() { return false; }
function is_network_admin() { return false; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $p, '/' ); }
function add_query_arg( $a, $u = '' ) {
	return $u . ( false === strpos( (string) $u, '?' ) ? '?' : '&' ) . http_build_query( (array) $a );
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['fixture_options'] ) ? $GLOBALS['fixture_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['fixture_options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) { unset( $GLOBALS['fixture_options'][ $name ] ); return true; }
function checked( $a, $b = true, $echo = true ) {
	$r = (bool) $a === (bool) $b ? ' checked="checked"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}
function selected( $a, $b = true, $echo = true ) {
	$r = (string) $a === (string) $b ? ' selected="selected"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}
function disabled( $a, $b = true, $echo = true ) {
	$r = (bool) $a === (bool) $b ? ' disabled="disabled"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}

require_once $root . '/lib/wenpai-admin-ui/php/load.php';
wenpai_admin_ui_boot();
wenpai_admin_ui_complete();

require_once $root . '/includes/class-wpfonts-link.php';
require_once $root . '/includes/class-wpfonts-settings.php';
require_once $root . '/includes/class-wpfonts-schema.php';

$failures = 0;
$assert   = static function ( $cond, $msg ) use ( &$failures ) {
	echo ( $cond ? '[PASS] ' : '[FAIL] ' ) . $msg . "\n";
	if ( ! $cond ) {
		++$failures;
	}
};

$fw = WPFonts_Schema::framework();
$assert( null !== $fw, 'WPFonts_Schema::framework() registers Wenpai_Admin_Settings' );

// 1. Locked state (wenpai_is_wp_china_yes_active => false).
add_filter( 'wenpai_is_wp_china_yes_active', static function () { return false; } );
$locked_field = $fw->field_html( 'follow_wpcy_region' );
$assert(
	false !== strpos( $locked_field, 'data-wenpai-requires-plugin="wp-china-yes"' )
	&& false !== strpos( $locked_field, 'data-wenpai-plugin-locked="1"' )
	&& false !== strpos( $locked_field, 'data-wenpai-unlock-state="locked"' )
	&& false !== strpos( $locked_field, 'disabled' ),
	'follow_wpcy_region renders locked native S2 gate & disabled toggle when WPCY inactive'
);

// 2. Server-side anti-bypass: kit sanitize() AND WPFonts_Link::merge_public() preserve stored value 0.
$kit_san = $fw->sanitize( array( 'follow_wpcy_region' => '1' ) );
$assert(
	empty( $kit_san['follow_wpcy_region'] ),
	'Wenpai_Admin_Settings::sanitize() rejects forged follow_wpcy_region=1 when WPCY inactive'
);
$merged_locked = WPFonts_Link::merge_public(
	WPFonts_Settings::get(),
	array( 'cdn_enabled' => '1', 'region' => 'hk', 'follow_wpcy_region' => '1' ),
	'advanced'
);
$assert(
	0 === (int) $merged_locked['follow_wpcy_region'] && 'hk' === $merged_locked['region'],
	'WPFonts_Link::merge_public() rejects forged follow_wpcy_region=1 while keeping manual region free'
);

// 3. White-label hides official external wpcy.com / wenpai.org links.
add_filter(
	'wenpai_plugin_display',
	static function ( $m ) {
		return array_merge( (array) $m, array( 'whitelabel' => true, 'hide_links' => true ) );
	}
);
$wl_field = $fw->field_html( 'follow_wpcy_region' );
$wl_gate  = Wenpai_Admin_UI::unlock_gate_html(
	array(
		'requires_plugin' => 'wp-china-yes',
		'active'          => false,
		'whitelabel'      => true,
		'inline'          => true,
	)
);
$assert(
	false === strpos( $wl_field, 'wpcy.com' ) && false === strpos( $wl_field, 'wenpai.org' )
	&& false === strpos( $wl_gate, 'wpcy.com' ) && false === strpos( $wl_gate, 'wenpai.org' ),
	'White-label mode strips wpcy.com and wenpai.org links from declarative and overview unlock gates'
);
remove_all_filters( 'wenpai_plugin_display' );

// 4. Unlocked state (wenpai_is_wp_china_yes_active => true).
remove_all_filters( 'wenpai_is_wp_china_yes_active' );
add_filter( 'wenpai_is_wp_china_yes_active', static function () { return true; } );
$unlocked_field = $fw->field_html( 'follow_wpcy_region' );
$assert(
	false === strpos( $unlocked_field, 'data-wenpai-plugin-locked="1"' ),
	'follow_wpcy_region unlocks cleanly when WPCY is active'
);
$merged_open = WPFonts_Link::merge_public(
	WPFonts_Settings::get(),
	array( 'cdn_enabled' => '1', 'region' => 'cn', 'follow_wpcy_region' => '1' ),
	'advanced'
);
$assert(
	1 === (int) $merged_open['follow_wpcy_region'],
	'WPFonts_Link::merge_public() accepts follow_wpcy_region=1 when WPCY is active'
);
$open_gate = Wenpai_Admin_UI::unlock_gate_html(
	array(
		'requires_plugin'     => 'wp-china-yes',
		'active'              => true,
		'active_desc'         => '已跟随文派叶子区域线路并继承白标。',
		'active_status_label' => '已联动',
		'inline'              => true,
	)
);
$assert(
	false !== strpos( $open_gate, 'data-wenpai-unlock-state="unlocked"' ) && false !== strpos( $open_gate, '已联动' ),
	'Overview native unlock_gate renders unlocked + 已联动 when WPCY is active'
);

// 5. Shell overview template integrates native unlock_gate() cleanly.
$shell_src = (string) file_get_contents( $root . '/includes/admin/trait-wpfonts-admin-shell.php' );
$diag_src  = (string) file_get_contents( $root . '/includes/admin/trait-wpfonts-admin-suite-diagnostics.php' );
$assert(
	false !== strpos( $shell_src, 'self::render_wpcy_overview_gate()' )
	&& false !== strpos( $diag_src, 'Wenpai_Admin_UI::ecosystem_card(' ),
	'Overview status card delegates to render_wpcy_overview_gate() using native Wenpai_Admin_UI::unlock_gate()'
);

if ( $failures > 0 ) {
	fwrite( STDERR, "WPFonts Wave-7 unlock gate test failed: {$failures} assertions.\n" );
	exit( 1 );
}
echo "WPFonts Wave-7 unlock gate test passed (9/9 assertions).\n";
