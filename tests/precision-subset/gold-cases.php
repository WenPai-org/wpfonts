<?php
/**
 * Gold-Standard 1-RTT delivery, canonical cache-key parity, preconnect deduplication,
 * metric-matched CJK fallbacks, and cross-end `windfonts-subsetd` signature compatibility.
 *
 * Included by `tests/precision-subset.php`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 6. 1-RTT `.woff2` URL contract (`text`, `exp`, `sig`, optional `vertical=1`) + allowlist.
$woff2_h = WPFonts_Precision_Subset::build_subset_woff2_url( $settings, 'ddjbt', '<h1>永和九年</h1>', $secret, $exp, false );
$woff2_v = WPFonts_Precision_Subset::build_subset_woff2_url( $settings, 'ddjbt', '<h1>永和九年</h1>', $secret, $exp, true );
$assert( 0 === strpos( $woff2_h, 'https://hk.windfonts.com/subset/ddjbt.woff2?text=' ), '1-RTT woff2 URL prefix mismatch: ' . $woff2_h );
$assert( false !== strpos( $woff2_h, '&exp=' . $exp . '&sig=' . $expected_sig ), '1-RTT woff2 exp/sig contract mismatch: ' . $woff2_h );
$assert( false === strpos( $woff2_h, 'vertical=1' ), 'horizontal woff2 URL should omit vertical=1' );
$assert( $woff2_v === $woff2_h . '&vertical=1', 'vertical woff2 URL did not append &vertical=1 cleanly: ' . $woff2_v );
$assert( WPFonts_Link::is_allowlisted( $woff2_h ) && WPFonts_Link::is_allowlisted( $woff2_v ), 'valid 1-RTT woff2 URL rejected by allowlist' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://evil.example/subset/ddjbt.woff2?text=a&exp=1&sig=b' ), 'foreign woff2 host passed allowlist' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://hk.windfonts.com/subset/../ddjbt.woff2?text=a&exp=1&sig=b' ), 'traversal woff2 path passed allowlist' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://hk.windfonts.com/subset/%2e%2e/ddjbt.woff2?text=a&exp=1&sig=b' ), 'encoded traversal woff2 path passed allowlist' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://hk.windfonts.com/subset/ddjbt.woff2?text=a&secret=leak' ), 'secret query param passed woff2 allowlist' );
$assert( ! WPFonts_Link::is_allowlisted( 'https://hk.windfonts.com/subset/ddjbt.woff2' ), 'queryless woff2 URL passed allowlist' );

// Explicitly disabled settings must return empty from build_subset_woff2_url.
$assert( '' === WPFonts_Precision_Subset::build_subset_woff2_url( array( 'cdn_enabled' => 0, 'region' => 'hk' ), 'ddjbt', '永和', $secret, $exp ), 'cdn_enabled=0 still built woff2 URL' );
$assert( '' === WPFonts_Precision_Subset::build_subset_woff2_url( array( 'cdn_enabled' => 1, 'precision_subset' => 0, 'region' => 'hk' ), 'ddjbt', '永和', $secret, $exp ), 'precision_subset=0 still built woff2 URL' );

// 7. `render_critical_preload_and_face` with metric overrides, vertical flag, and raw CSS `&`.
$critical_html = WPFonts_Precision_Subset::render_critical_preload_and_face(
	$settings,
	'wenfeng-ddjbt',
	'<h1>永和九年</h1>',
	'windfonts-ddjbt',
	array(
		'size-adjust'       => '102.5%',
		'ascent-override'   => '92%',
		'descent-override'  => '22%',
		'line-gap-override' => '0%',
		'evil-prop'         => 'expression(alert(1))',
		'size_adjust'       => 'bad-value',
	),
	$secret,
	$exp,
	false
);
$assert( false !== strpos( $critical_html, '<link rel="preload" as="font" type="font/woff2" href="' . $woff2_h . '" crossorigin fetchpriority="high" ' . WPFonts_Link::CDN_LICENSE_ATTR . '>' ), 'critical preload tag mismatch' );
$assert( false !== strpos( $critical_html, '<style id="wpfonts-critical-face">' . WPFonts_Link::CDN_CSS_LICENSE_NOTE ), 'critical style missing id or minifier-safe CSS bang license comment' );
$assert( false !== strpos( $critical_html, 'font-family:"windfonts-ddjbt"' ), 'critical @font-face missing family name' );
$assert( false !== strpos( $critical_html, "src:url('" . $woff2_h . "') format('woff2')" ), 'critical @font-face src URL mismatch' );
$assert( false !== strpos( $critical_html, 'font-display:swap' ), 'critical @font-face missing font-display:swap' );
$assert( false !== strpos( $critical_html, 'unicode-range:U+4E5D,U+548C,U+5E74,U+6C38' ), 'critical @font-face missing unicode-range' );
$assert( false !== strpos( $critical_html, 'size-adjust:102.5%;ascent-override:92%;descent-override:22%;line-gap-override:0%' ), 'metric overrides missing or malformed: ' . $critical_html );
$assert( false === strpos( $critical_html, 'evil-prop' ) && false === strpos( $critical_html, 'alert(' ), 'unsafe metric descriptor leaked into @font-face' );

// Vertical flag + default flagship local metric-override fallback when $metrics is empty.
$critical_v = WPFonts_Precision_Subset::render_critical_preload_and_face( $settings, 'wenfeng-ddjbt', '<h1>永和九年</h1>', 'windfonts-ddjbt', array(), $secret, $exp, true );
$assert( false !== strpos( $critical_v, '&vertical=1' ), 'vertical critical render omitted &vertical=1' );
$assert( false !== strpos( $critical_v, 'windfonts-ddjbt Fallback' ), 'flagship local metric-override fallback face missing' );

// 8. 1-RTT fallback matrix: disabled / unkeyed / breaker / empty / invisible / VS-only / >300.
$assert( '' !== WPFonts_Precision_Subset::render_critical_preload_and_face( $settings, 'wenfeng-ddjbt', $chars_300, 'windfonts-ddjbt', array(), $secret, $exp ), '300 unique chars should render 1-RTT critical face' );
$assert( '' === WPFonts_Precision_Subset::render_critical_preload_and_face( $settings, 'wenfeng-ddjbt', $chars_301, 'windfonts-ddjbt', array(), $secret, $exp ), '>300 chars must return empty for silent static CSS fallback' );
$assert( '' === WPFonts_Precision_Subset::render_critical_preload_and_face( $settings, 'wenfeng-ddjbt', "<div>&nbsp;\xE2\x80\x8B\xEF\xBB\xBF\xC2\xAD</div>", 'windfonts-ddjbt', array(), $secret, $exp ), 'invisible-only input must fall back silently' );
$assert( '' === WPFonts_Precision_Subset::render_critical_preload_and_face( $settings, 'wenfeng-ddjbt', "\xEF\xB8\x80\xF3\xA0\x84\x80", 'windfonts-ddjbt', array(), $secret, $exp ), 'variation-selector-only input must fall back silently' );
$assert( '' === WPFonts_Precision_Subset::render_critical_preload_and_face( $settings, 'wenfeng-ddjbt', '<h1>永和</h1>', 'windfonts-ddjbt', array(), '', $exp ), 'unkeyed critical render must return empty' );
$assert( '' === WPFonts_Precision_Subset::render_critical_preload_and_face( $off_cfg, 'wenfeng-ddjbt', '<h1>永和</h1>', 'windfonts-ddjbt', array(), $secret, $exp ), 'disabled critical render must return empty' );

// Embed-level breaker fallback: enqueues static CSS and prints zero preload/style tags.
WPFonts_Precision_Subset::trip_breaker( 120 );
$assert( '' === WPFonts_Precision_Subset::render_critical_preload_and_face( $settings, 'wenfeng-ddjbt', '<h1>永和</h1>', 'windfonts-ddjbt', array(), $secret, $exp ), 'tripped breaker must return empty from critical render' );
$GLOBALS['wpfonts_post_content'] = '<h2 class="wp-block-heading has-wenfeng-ddjbt-font-family">群贤毕至</h2>';
$GLOBALS['wpfonts_enqueued']     = array();
WPFonts_Embed::reset_hints();
WPFonts_Embed::enqueue();
$assert( isset( $GLOBALS['wpfonts_enqueued']['wpfonts-cdn'] ) && 'https://jp.windfonts.com/api/css?family=wenfeng-ddjbt&subset=zh-common' === $GLOBALS['wpfonts_enqueued']['wpfonts-cdn'], 'breaker fallback did not enqueue static CDN CSS' );
ob_start();
WPFonts_Embed::print_critical_subsets();
WPFonts_Embed::print_license_note();
$trip_head = (string) ob_get_clean();
$assert( false === strpos( $trip_head, 'rel="preload"' ) && false === strpos( $trip_head, 'wpfonts-critical-face' ), 'tripped breaker still emitted 1-RTT preload/style' );
$assert( 1 === substr_count( $trip_head, WPFonts_Link::CDN_LICENSE_NOTE ), 'breaker fallback omitted CDN_LICENSE_NOTE' );
$trip_link = WPFonts_Embed::style_loader_tag(
	"<link rel='stylesheet' id='wpfonts-cdn-css' href='" . $GLOBALS['wpfonts_enqueued']['wpfonts-cdn'] . "' media='all' />",
	'wpfonts-cdn',
	$GLOBALS['wpfonts_enqueued']['wpfonts-cdn'],
	'all'
);
$assert( false !== strpos( $trip_link, WPFonts_Link::CDN_LICENSE_ATTR ), 'breaker fallback stylesheet link omitted data-windfonts-license' );
$subset_link = WPFonts_Embed::style_loader_tag(
	'<link rel="stylesheet" id="wpfonts-cdn-css" href="' . $res_ok['url'] . '" media="all">',
	'wpfonts-cdn',
	$res_ok['url'],
	'all'
);
$assert( false !== strpos( $subset_link, WPFonts_Link::CDN_LICENSE_ATTR ), 'precision subset stylesheet link omitted data-windfonts-license' );
WPFonts_Precision_Subset::reset_breaker();

// 9. Canonical HTML extractor cache-splitting parity (logged-in editor vs anonymous + ZWSP/NBSP).
$anon_html   = '<header><nav><a href="/">首页</a></nav></header><main><h1>永和 九年</h1></main>';
$editor_html =
	'<div id="wpadminbar" class="nojq nojs">'
	. '<div class="quicklinks" id="wp-toolbar"><nav><ul><li>Howdy, SuperEditor</li><li>Edit Post 999</li></ul></nav></div>'
	. '<div class="ab-sub-wrapper"><span>AdminOnlyDraft</span></div>'
	. '</div>'
	. '<!-- wp:heading {"level":1} --><!-- <h1>CommentGhost</h1> --><!-- /wp:heading -->'
	. '<svg viewBox="0 0 24 24"><title>SvgIconTitle</title><svg><text>NestedSvg</text></svg></svg>'
	. '<template><h1>TemplateHeading</h1><template><h2>DeepTpl</h2></template></template>'
	. '<noscript><nav>NoScriptNav</nav></noscript>'
	. '<script>var x = "<h1>ScriptFake</h1>";</script>'
	. '<style>h1::after{content:"StyleFake"}</style>'
	. "<header><nav><a href=\"/\">  首页&nbsp;\xE2\x80\x8B\xEF\xBB\xBF</a></nav></header>"
	. "<main><h1>\xEF\xBB\xBF永\xE2\x80\x8B和&nbsp;&nbsp;\xE2\x80\x8C\xE2\x80\x8D\xC2\xAD九年&nbsp;</h1></main>";

$canon_anon   = WPFonts_Precision_Subset::canonicalize( WPFonts_Precision_Subset::collect_front_texts( $anon_html ), true );
$canon_editor = WPFonts_Precision_Subset::canonicalize( WPFonts_Precision_Subset::collect_front_texts( $editor_html ), true );
$assert( $canon_anon['codepoints'] === $canon_editor['codepoints'], 'logged-in editor vs anonymous codepoints drifted: ' . $canon_anon['hex'] . ' vs ' . $canon_editor['hex'] );
$assert( $canon_anon['hex'] === $canon_editor['hex'], 'logged-in editor vs anonymous sorted_hex drifted' );
$assert( $canon_anon['hash'] === $canon_editor['hash'] && '' !== $canon_anon['hash'], 'logged-in editor vs anonymous hash drifted' );

$url_anon   = WPFonts_Precision_Subset::build_subset_woff2_url( $settings, 'ddjbt', WPFonts_Precision_Subset::collect_front_texts( $anon_html ), $secret, $exp );
$url_editor = WPFonts_Precision_Subset::build_subset_woff2_url( $settings, 'ddjbt', WPFonts_Precision_Subset::collect_front_texts( $editor_html ), $secret, $exp );
$assert( $url_anon === $url_editor && '' !== $url_anon, 'logged-in editor vs anonymous woff2 URL/HMAC drifted' );

// Direct `strip_html_to_text` parity on full HTML (not only collect_front_texts).
$direct_anon   = WPFonts_Precision_Subset::canonicalize( $anon_html, true );
$direct_editor = WPFonts_Precision_Subset::canonicalize( $editor_html, true );
$assert( $direct_anon['hex'] === $direct_editor['hex'], 'direct canonicalize leaked wpadminbar/svg/template/noscript/comment/ZWSP: ' . $direct_editor['hex'] );

// 10. Exact cross-end compatibility with `windfonts-subsetd` (`src/canonical.rs` + `src/auth.rs`).
$rust_auth_c   = WPFonts_Precision_Subset::canonicalize( "文风\xC2\xA0\xE2\x80\x8B2026", false );
$rust_auth_hex = '0020,0030,0032,0036,6587,98ce';
$rust_auth_sig = WPFonts_Precision_Subset::sign( 'syhtcn', $rust_auth_c['hex'], 2000000000, 'test-edge-hmac-key' );
$assert( $rust_auth_hex === $rust_auth_c['hex'], 'windfonts-subsetd auth.rs sorted_hex mismatch: ' . $rust_auth_c['hex'] );
$assert(
	hash_hmac( 'sha256', 'syhtcn|0020,0030,0032,0036,6587,98ce|2000000000', 'test-edge-hmac-key' ) === $rust_auth_sig,
	'windfonts-subsetd auth.rs HMAC-SHA256 mismatch'
);
$assert(
	hash( 'sha256', 'syhtcn:v1:0020,0030,0032,0036,6587,98ce' ) === WPFonts_Precision_Subset::cache_key( 'syhtcn', $rust_auth_c['hex'], true ),
	'windfonts-subsetd vertical cache_key mismatch'
);

$rust_a = WPFonts_Precision_Subset::canonicalize( '文风 字体2026！', false );
$rust_b = WPFonts_Precision_Subset::canonicalize( "\xEF\xBB\xBF\x00\n！6202体字\xC2\xA0风\xE2\x80\x8B\xC2\xAD\xE2\x81\xA0文\x7F\xC2\x85", false );
$assert( $rust_a['codepoints'] === $rust_b['codepoints'], 'windfonts-subsetd canonical.rs permutation/invisible parity failed' );
$assert( $rust_a['hex'] === $rust_b['hex'] && $rust_a['unicode_range'] === $rust_b['unicode_range'], 'windfonts-subsetd canonical.rs hex/unicode_range mismatch' );

// 11. Preconnect polish: upgrades non-CORS origin, deduplicates repeated entries, drops unused WindFonts hosts.
$GLOBALS['wpfonts_post_content'] = '<h2 class="wp-block-heading has-wenfeng-ddjbt-font-family">群贤毕至</h2>';
WPFonts_Embed::reset_hints();
$merged_hints = WPFonts_Embed::resource_hints(
	array(
		'https://fonts.example',
		'https://cn.windfonts.com',
		'https://jp.windfonts.com/',
		array( 'href' => 'https://jp.windfonts.com' ),
	),
	'preconnect'
);
$assert( 2 === count( $merged_hints ), 'preconnect failed to drop unused cn host or deduplicate jp host, got ' . count( $merged_hints ) );
$assert( 'https://fonts.example' === $merged_hints[0], 'unrelated preconnect origin was mutated' );
$assert(
	is_array( $merged_hints[1] ) && 'https://jp.windfonts.com' === $merged_hints[1]['href'] && in_array( 'crossorigin', $merged_hints[1], true ),
	'existing non-CORS WindFonts preconnect was not upgraded with crossorigin'
);

// 12. Strict <= 350-line budget across every touched/new PHP file.
$gold_budget_files = array(
	'includes/subset/trait-wpfonts-precision-canonical.php',
	'includes/subset/trait-wpfonts-precision-critical.php',
	'includes/subset/class-wpfonts-precision-subset.php',
	'includes/class-wpfonts-embed.php',
	'includes/embed/trait-wpfonts-embed-hints.php',
	'includes/embed/trait-wpfonts-embed-preview.php',
	'includes/link/trait-wpfonts-link-allowlist.php',
	'includes/link/trait-wpfonts-link-embed-probe.php',
	'includes/cjk/trait-wpfonts-cjk-fallbacks.php',
	'includes/cjk/trait-wpfonts-cjk-css.php',
	'includes/class-wpfonts-cjk.php',
	'includes/class-wpfonts-usage.php',
	'includes/admin/trait-wpfonts-admin-catalog-fields.php',
	'includes/updater/trait-wpfonts-updater-hooks.php',
	'uninstall.php',
	'tests/precision-subset.php',
	'tests/precision-subset/gold-cases.php',
);
foreach ( $gold_budget_files as $rel ) {
	$lines = count( file( dirname( dirname( __DIR__ ) ) . '/' . $rel ) );
	$assert( $lines <= 350, "File {$rel} exceeds 350-line budget ({$lines}L)" );
}
