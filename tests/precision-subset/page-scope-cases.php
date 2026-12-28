<?php
/**
 * Full-page precision subset scope (`page` mode, compact `c=` codec, <=1200 cap, VF weight range).
 *
 * Included at the end of `tests/precision-subset.php`.
 *
 * @package WPFonts
 */

if ( ! isset( $assert, $secret, $exp ) ) {
	exit( 1 );
}

$page_settings = array(
	'cdn_enabled'            => 1,
	'region'                 => 'hk',
	'subset'                 => 'zh-common',
	'precision_subset'       => 1,
	'precision_subset_scope' => 'page',
);
$chars_500 = '';
for ( $i = 0; $i < 500; $i++ ) {
	$chars_500 .= WPFonts_Precision_Subset::codepoint_to_utf8( 0x4E00 + $i * 3 );
}
$chars_1201 = '';
for ( $i = 0; $i < 1201; $i++ ) {
	$chars_1201 .= WPFonts_Precision_Subset::codepoint_to_utf8( 0x4E00 + $i );
}
$res_page_500  = WPFonts_Precision_Subset::resolve_stylesheet_url( $page_settings, 'wenfeng-syhtcn', '<article><p>' . $chars_500 . '</p></article>', 'zh-common', 'WF-Syhtcn', $secret, $exp );
$res_page_1201 = WPFonts_Precision_Subset::resolve_stylesheet_url( $page_settings, 'wenfeng-syhtcn', $chars_1201, 'zh-common', 'WF-Syhtcn', $secret, $exp );
$assert( 'subset' === $res_page_500['mode'] && 500 === $res_page_500['count'], 'page mode 500 chars did not select subset mode' );
$assert( false !== strpos( $res_page_500['url'], '?c=' ), 'page mode URL did not use compact c= encoding: ' . $res_page_500['url'] );
$assert( strlen( $res_page_500['url'] ) < 1100, 'page mode 500-char compact URL unexpectedly long: ' . strlen( $res_page_500['url'] ) );
$assert( WPFonts_Link::is_allowlisted( $res_page_500['url'] ), 'page mode compact c= URL rejected by allowlist' );
$assert( 'static' === $res_page_1201['mode'], '>1200 unique chars in page mode did not fall back to static CSS' );

$vf_crit = WPFonts_Precision_Subset::build_critical_preload_and_face(
	$page_settings,
	'wenfeng-opsa',
	'<h1>文风云可变字体</h1><p>实测内容</p>',
	'OPPO Sans 4.0',
	array( 'font-weight' => '100 700' ),
	$secret,
	$exp
);
$assert( '' !== $vf_crit['url'] && false !== strpos( $vf_crit['url'], '?c=' ), 'VF page preload URL missing compact c=' );
$assert( false !== strpos( $vf_crit['face_css'], 'font-weight:100 700;' ), 'VF inline @font-face missing font-weight:100 700: ' . $vf_crit['face_css'] );

$GLOBALS['wpfonts_singular']     = true;
$GLOBALS['wpfonts_post_title']   = '全页文章子集实测';
$GLOBALS['wpfonts_post_content'] = '<div id="wpadminbar"><span>管理员隐藏栏</span></div><article><h2>正文测试</h2><p>文风云按页精准定字子集包含正文段落与难字赢囊鬱。</p><script>var secret="忽略脚本";</script></article>';
$GLOBALS['wpfonts_options']['wpfonts_settings'] = array(
	'cdn_enabled'            => 1,
	'region'                 => 'jp',
	'subset'                 => 'zh-common',
	'conditional_load'       => 1,
	'precision_subset'       => 1,
	'precision_subset_scope' => 'page',
	'cjk_body'               => 'cloud:wenfeng-syhtcn',
	'faces'                  => array(
		array( 'family' => 'wenfeng-syhtcn', 'name' => '思源黑体 CN', 'css_face' => 'WF-Syhtcn', 'subset' => 'zh-common' ),
	),
);
$GLOBALS['wpfonts_enqueued'] = array();
WPFonts_Embed::reset_hints();
WPFonts_Embed::enqueue();
$assert( array() === $GLOBALS['wpfonts_enqueued'], 'page mode body font should use 1-RTT preload instead of static CSS enqueue' );
ob_start();
WPFonts_Embed::print_critical_subsets();
$page_head = (string) ob_get_clean();
$assert( false !== strpos( $page_head, 'https://jp.windfonts.com/subset/syhtcn.woff2?c=' ), 'page mode head missing 1-RTT compact woff2 preload for cjk_body' );
$assert( false !== strpos( $page_head, 'font-family:"WF-Syhtcn"' ), 'page mode inline @font-face missing WF-Syhtcn' );
$page_texts = WPFonts_Precision_Subset::collect_page_texts( $GLOBALS['wpfonts_post_content'] );
$page_canon = WPFonts_Precision_Subset::canonicalize( $page_texts, true );
$assert( false !== strpos( $page_canon['text'], '赢' ), 'page texts missed body glyph 赢' );
$assert( false === strpos( $page_canon['text'], '管' ) && false === strpos( $page_canon['text'], '脚' ), 'page texts leaked #wpadminbar or <script> content' );
