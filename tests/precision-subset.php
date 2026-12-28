<?php
/**
 * Dual-end v2 contract tests:
 * 1. Precision subset canonicalization, HTML stripping, codepoint sorting, and HMAC-SHA256 signing.
 * 2. <= 300 char signed `/subset/` URL generation and > 300 / empty / unkeyed / breaker static fallback.
 * 3. Locale-aware CJK sans-serif recommendations without overwriting saved user choices.
 * 4. Automatic `wp_resource_hints` `preconnect` (`crossorigin`) and `conditional_load` filtering.
 * 5. `WPFonts_Link::CDN_LICENSE_NOTE` preservation and strict allowlist anti-injection checks.
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['wpfonts_options']                  = array();
$GLOBALS['wpfonts_hooks']                    = array();
$GLOBALS['wpfonts_enqueued']                 = array();
$GLOBALS['wpfonts_transients']               = array();
$GLOBALS['wpfonts_locale']                   = 'zh_CN';
$GLOBALS['wpfonts_singular']                 = false;
$GLOBALS['wpfonts_post_content']             = '';
$GLOBALS['wpfonts_post_title']               = '';
$GLOBALS['wpfonts_blog_name']                = '';
$GLOBALS['wpfonts_global_styles']            = array();
$GLOBALS['_wp_current_template_content']     = '';

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wpfonts_hooks'][] = array( 'action', $hook, $callback, $priority, $accepted_args );
}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wpfonts_hooks'][] = array( 'filter', $hook, $callback, $priority, $accepted_args );
}
function __( $text, $domain = 'default' ) {
	unset( $domain );
	return (string) $text;
}
function is_admin() {
	return false;
}
function is_user_logged_in() {
	return false;
}
function current_user_can( $cap ) {
	unset( $cap );
	return false;
}
function determine_locale() {
	return $GLOBALS['wpfonts_locale'];
}
function get_locale() {
	return $GLOBALS['wpfonts_locale'];
}
function is_singular() {
	return ! empty( $GLOBALS['wpfonts_singular'] );
}
function get_post() {
	return (object) array( 'post_content' => $GLOBALS['wpfonts_post_content'] );
}
function get_the_title() {
	return (string) $GLOBALS['wpfonts_post_title'];
}
function get_bloginfo( $show = '' ) {
	return 'name' === $show ? (string) $GLOBALS['wpfonts_blog_name'] : '';
}
function wp_get_global_styles() {
	return $GLOBALS['wpfonts_global_styles'];
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpfonts_options'] ) ? $GLOBALS['wpfonts_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['wpfonts_options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['wpfonts_options'][ $name ] );
	return true;
}
function get_transient( $key ) {
	return isset( $GLOBALS['wpfonts_transients'][ $key ] ) ? $GLOBALS['wpfonts_transients'][ $key ] : false;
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
	$GLOBALS['wpfonts_enqueued'][ $handle ] = $src;
}
function wp_add_inline_style( $handle, $css ) {
	unset( $handle, $css );
	return true;
}
function esc_url( $url ) {
	return (string) $url;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $text ) {
	return esc_html( $text );
}
function esc_attr__( $text, $domain = 'default' ) {
	unset( $domain );
	return esc_attr( $text );
}

require dirname( __DIR__ ) . '/includes/class-wpfonts-link.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-health.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-settings.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-packages.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-library.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-cjk.php';
require dirname( __DIR__ ) . '/includes/subset/class-wpfonts-precision-subset.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-embed.php';

$failures = array();
$assert   = static function ( $condition, $message ) use ( &$failures ) {
	if ( ! $condition ) {
		$failures[] = $message;
	}
};

// 1. Canonicalization: HTML/script stripping, entity decoding, control filtering, and order independence.
$c1 = WPFonts_Precision_Subset::canonicalize(
	array(
		'<h1>文风&amp;字库<script>alert(1)</script></h1>',
		"<nav>A\r\n\t\x00\x7F字永&#x6C38;</nav>",
	)
);
$c2 = WPFonts_Precision_Subset::canonicalize( '永字库风文&A' );
$assert( $c1['hex'] === $c2['hex'], 'shuffled HTML vs plain text produced different sorted_hex: ' . $c1['hex'] . ' vs ' . $c2['hex'] );
$assert( $c1['hash'] === $c2['hash'] && '' !== $c1['hash'], 'canonical content hash drifted across permutations' );
$assert( $c1['text'] === $c2['text'], 'canonical sorted text drifted across permutations' );
$assert( 7 === $c1['count'], 'expected 7 unique codepoints (&, A, 字, 库, 文, 永, 风), got ' . $c1['count'] );
$assert( '0026,0041,5b57,5e93,6587,6c38,98ce' === $c1['hex'], 'unexpected sorted_hex: ' . $c1['hex'] );
$assert(
	WPFonts_Precision_Subset::cache_key( 'ddjbt', $c1['hex'], false ) === hash( 'sha256', 'ddjbt:v0:0026,0041,5b57,5e93,6587,6c38,98ce' ),
	'subsetd cache_key format mismatch'
);

// 2. <= 300 chars signed URL vs > 300 chars / empty / unkeyed / tripped-breaker fallback.
$secret   = 'wf_subset_hmac_secret_2026';
$exp      = 1800000000;
$settings = array(
	'cdn_enabled'      => 1,
	'region'           => 'hk',
	'subset'           => 'zh-common',
	'precision_subset' => 1,
);

$res_ok       = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, 'wenfeng-ddjbt', '<h1>永和九年</h1>', 'zh-common', 'windfonts-ddjbt', $secret, $exp );
$expected_hex = '4e5d,548c,5e74,6c38';
$expected_sig = hash_hmac( 'sha256', 'ddjbt|' . $expected_hex . '|' . $exp, $secret );
$assert( 'subset' === $res_ok['mode'], 'valid <=300 request did not select subset mode' );
$assert( 0 === strpos( $res_ok['url'], 'https://hk.windfonts.com/subset/ddjbt/css?' ), 'subset URL host/path mismatch: ' . $res_ok['url'] );
$assert( false !== strpos( $res_ok['url'], 'sig=' . $expected_sig ), 'HMAC-SHA256 sig mismatch in subset URL' );
$assert( false !== strpos( $res_ok['url'], 'exp=' . $exp ), 'exp parameter missing in subset URL' );
$assert( WPFonts_Link::CDN_LICENSE_NOTE === $res_ok['license_note'], 'subset resolution dropped CDN_LICENSE_NOTE' );
$assert( WPFonts_Link::CDN_LICENSE_ATTR === $res_ok['license_attr'], 'subset resolution dropped CDN_LICENSE_ATTR' );
$assert( WPFonts_Link::is_allowlisted( $res_ok['url'] ), 'valid subset CSS URL rejected by allowlist' );

// Exact 300 unique CJK codepoints passes; 301 falls back to static CDN CSS.
$chars_300 = '';
$chars_301 = '';
for ( $i = 0; $i < 301; $i++ ) {
	$ch = WPFonts_Precision_Subset::codepoint_to_utf8( 0x4E00 + $i );
	if ( $i < 300 ) {
		$chars_300 .= $ch;
	}
	$chars_301 .= $ch;
}
$res_300 = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, 'wenfeng-ddjbt', $chars_300, 'zh-common', 'windfonts-ddjbt', $secret, $exp );
$res_301 = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, 'wenfeng-ddjbt', $chars_301, 'zh-common', 'windfonts-ddjbt', $secret, $exp );
$static_ddjbt = 'https://hk.windfonts.com/api/css?family=wenfeng-ddjbt&subset=zh-common';
$assert( 'subset' === $res_300['mode'] && 300 === $res_300['count'], '300 unique chars should stay in subset mode' );
$assert( 'static' === $res_301['mode'] && $static_ddjbt === $res_301['url'], '>300 unique chars did not fall back to static CSS' );

$res_empty  = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, 'wenfeng-ddjbt', "<div>\r\n\t</div>", 'zh-common', 'windfonts-ddjbt', $secret, $exp );
$res_nokey  = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, 'wenfeng-ddjbt', '<h1>永和</h1>', 'zh-common', 'windfonts-ddjbt', '', $exp );
$off_cfg    = array_merge( $settings, array( 'precision_subset' => 0 ) );
$res_off    = WPFonts_Precision_Subset::resolve_stylesheet_url( $off_cfg, 'wenfeng-ddjbt', '<h1>永和</h1>', 'zh-common', 'windfonts-ddjbt', $secret, $exp );
$assert( 'static' === $res_empty['mode'] && $static_ddjbt === $res_empty['url'], '0-char input did not fall back to static CSS' );
$assert( 'static' === $res_nokey['mode'] && $static_ddjbt === $res_nokey['url'], 'missing secret did not fall back to static CSS' );
$assert( 'static' === $res_off['mode'] && $static_ddjbt === $res_off['url'], 'disabled precision_subset did not fall back to static CSS' );

WPFonts_Precision_Subset::trip_breaker( 120 );
$res_tripped = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, 'wenfeng-ddjbt', '<h1>永和</h1>', 'zh-common', 'windfonts-ddjbt', $secret, $exp );
$assert( 'static' === $res_tripped['mode'] && $static_ddjbt === $res_tripped['url'], 'tripped circuit breaker did not fall back to static CSS' );
WPFonts_Precision_Subset::reset_breaker();

// 3. License note & allowlist anti-injection assertions.
$embed_html = WPFonts_Precision_Subset::render_embed_html( $res_ok['url'] );
$assert( 0 === strpos( $embed_html, WPFonts_Link::CDN_LICENSE_NOTE ), 'subset embed HTML missing leading CDN_LICENSE_NOTE' );
$assert( false !== strpos( $embed_html, '<link rel="preconnect" href="https://hk.windfonts.com" crossorigin>' ), 'subset embed HTML missing crossorigin preconnect' );
$assert( false !== strpos( $embed_html, WPFonts_Link::CDN_LICENSE_ATTR ), 'subset embed HTML missing minifier-safe data-windfonts-license attribute' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://evil.example/subset/ddjbt/css?text=a&sig=b&exp=1' ), 'foreign subset host passed allowlist' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://cn.windfonts.com/subset/../../etc/css?text=a' ), 'traversal subset path passed allowlist' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://cn.windfonts.com/subset/ddjbt/css?text=a&secret=leak' ), 'secret query param passed allowlist' );
$assert( '' === WPFonts_Precision_Subset::clean_font_slug( '../ddjbt' ), 'traversal slug passed clean_font_slug' );

// 4. Locale-aware CJK sans recommendations + strict non-destructive guarantee.
$assert( 'wenfeng-syhtcn' === WPFonts_CJK::recommended_sans_token( 'zh_CN' ), 'zh_CN should recommend wenfeng-syhtcn' );
$assert( 'wenfeng-syhtcn' === WPFonts_CJK::recommended_sans_token( 'zh-Hans' ), 'zh-Hans should recommend wenfeng-syhtcn' );
$assert( 'wenfeng-syhttw' === WPFonts_CJK::recommended_sans_token( 'zh_TW' ), 'zh_TW should recommend wenfeng-syhttw' );
$assert( 'wenfeng-syhthk' === WPFonts_CJK::recommended_sans_token( 'zh_HK' ), 'zh_HK should recommend wenfeng-syhthk' );
$assert( 'wenfeng-syhtjp' === WPFonts_CJK::recommended_sans_token( 'ja' ), 'ja should recommend wenfeng-syhtjp' );
$assert( 'wenfeng-syhtcjk' === WPFonts_CJK::recommended_sans_token( 'en_US' ), 'en_US should retain wenfeng-syhtcjk' );

$GLOBALS['wpfonts_locale'] = 'zh_TW';
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array(
	'cdn_enabled'  => 1,
	'family'       => 'wenfeng-syhtcn',
	'cjk_fallback' => 'cloud:wenfeng-syhtcn',
);
$loaded_tw = WPFonts_Settings::get();
$assert( 'wenfeng-syhtcn' === $loaded_tw['family'], 'locale recommendation overwrote saved family' );
$assert( 'cloud:wenfeng-syhtcn' === $loaded_tw['cjk_fallback'], 'locale recommendation overwrote saved cjk_fallback' );
$tw_hint = WPFonts_Health::locale_check( $loaded_tw, 'zh_TW' );
$assert( 'mismatch' === $tw_hint['status'] && 'wenfeng-syhttw' === $tw_hint['recommended'], 'zh_TW mismatch health hint missing' );

// 5. Automatic `wp_resource_hints` preconnect & `conditional_load` filtering.
$GLOBALS['wpfonts_options']['wpfonts_subset_secret'] = $secret;
$GLOBALS['wpfonts_singular']                         = true;
$GLOBALS['wpfonts_blog_name']                        = '文派茶馆';
$GLOBALS['wpfonts_post_title']                       = '兰亭集序';

// CDN off -> zero preconnect hints.
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array( 'cdn_enabled' => 0, 'region' => 'jp' );
WPFonts_Embed::reset_hints();
$assert( array() === WPFonts_Embed::resource_hints( array(), 'preconnect' ), 'CDN off injected a preconnect hint' );

// Conditional load ON: 2 confirmed faces (`wenfeng-ddjbt` used in h2, `wenfeng-zmxs` unused) on JP region + precision subset ON.
$GLOBALS['wpfonts_post_content']                = '<h2 class="wp-block-heading has-wenfeng-ddjbt-font-family">群贤毕至</h2><p>正文使用系统字体。</p>';
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array(
	'cdn_enabled'      => 1,
	'region'           => 'jp',
	'subset'           => 'zh-common',
	'conditional_load' => 1,
	'precision_subset' => 1,
	'faces'            => array(
		array( 'family' => 'wenfeng-ddjbt', 'name' => '钉钉进步体', 'css_face' => 'windfonts-ddjbt', 'subset' => 'zh-common' ),
		array( 'family' => 'wenfeng-zmxs', 'name' => '志莽行书', 'css_face' => 'windfonts-zmxs', 'subset' => 'zh-common' ),
	),
);
$GLOBALS['wpfonts_enqueued'] = array();
WPFonts_Embed::reset_hints();
$hints = WPFonts_Embed::resource_hints( array(), 'preconnect' );
$assert( 1 === count( $hints ) && 'https://jp.windfonts.com' === $hints[0]['href'] && in_array( 'crossorigin', $hints[0], true ), 'jp preconnect crossorigin hint missing' );
$assert( array() === WPFonts_Embed::resource_hints( array(), 'dns-prefetch' ), 'non-preconnect relation should not receive preconnect entry' );

WPFonts_Embed::enqueue();
$assert( array() === $GLOBALS['wpfonts_enqueued'], '1-RTT precision subset should not enqueue redundant 2-RTT CSS, got ' . count( $GLOBALS['wpfonts_enqueued'] ) );

ob_start();
WPFonts_Embed::print_critical_subsets();
WPFonts_Embed::print_license_note();
$head_note = (string) ob_get_clean();
$assert( 1 === substr_count( $head_note, WPFonts_Link::CDN_LICENSE_NOTE ), 'front head must emit CDN_LICENSE_NOTE exactly once when 1-RTT subset prints' );
$assert( false === strpos( $head_note, 'rel="preconnect"' ), 'print_critical_subsets/print_license_note duplicated preconnect after wp_resource_hints already ran' );
$assert( false !== strpos( $head_note, '<link rel="preload" as="font" type="font/woff2" href="https://jp.windfonts.com/subset/ddjbt.woff2?' ), 'front head omitted 1-RTT woff2 preload link' );
$assert( false !== strpos( $head_note, 'crossorigin fetchpriority="high" ' . WPFonts_Link::CDN_LICENSE_ATTR . '>' ), '1-RTT preload link missing crossorigin fetchpriority="high" or data-windfonts-license' );
$assert( false !== strpos( $head_note, '<style id="wpfonts-critical-face">' . WPFonts_Link::CDN_CSS_LICENSE_NOTE ), 'front head inline critical @font-face style missing minifier-safe CSS bang license comment' );
$assert( false !== strpos( $head_note, 'font-family:"windfonts-ddjbt"' ), 'inline critical @font-face missing family name' );
$assert( false !== strpos( $head_note, 'font-display:swap' ), 'inline critical @font-face missing font-display:swap' );
$style_tag_hooked = false;
foreach ( $GLOBALS['wpfonts_hooks'] as $h ) {
	if ( 'filter' === $h[0] && 'style_loader_tag' === $h[1] ) {
		$style_tag_hooked = true;
		break;
	}
}
$assert( $style_tag_hooked, 'WPFonts_Embed::init() did not register style_loader_tag filter' );

// Unused page under conditional_load = 1 -> zero stylesheets, zero preconnect, zero license note.
$GLOBALS['wpfonts_post_content'] = '<p>纯系统字体段落，未引用任何艺术字。</p>';
$GLOBALS['wpfonts_enqueued']     = array();
WPFonts_Embed::reset_hints();
$assert( array() === WPFonts_Embed::resource_hints( array(), 'preconnect' ), 'unused page under conditional_load still injected preconnect' );
WPFonts_Embed::enqueue();
$assert( array() === $GLOBALS['wpfonts_enqueued'], 'unused page under conditional_load still enqueued CSS' );

require __DIR__ . '/precision-subset/gold-cases.php';
require __DIR__ . '/precision-subset/page-scope-cases.php';

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: precision subset, 1-RTT preload+@font-face, canonical cache-key parity, windfonts-subsetd HMAC compatibility, fallback, and crossorigin preconnect verified.\n";
