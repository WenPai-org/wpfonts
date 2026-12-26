<?php
/**
 * Fixture HTML and CSS contract assertions for render-fixtures.php.
 */

$catalog_html = (string) file_get_contents( $out . '/settings-catalog.html' );
$missing_html = (string) file_get_contents( $out . '/settings-css-missing.html' );
foreach ( array( 'wenfeng-comfortaa', 'wenfeng-cormorant', 'wenfeng-cuprum', 'wenfeng-zhi-mang-xing' ) as $fake_family ) {
	if ( false !== strpos( $catalog_html, $fake_family ) ) {
		fwrite( STDERR, "settings catalog fixture still offers {$fake_family}.\n" );
		exit( 1 );
	}
}
if ( false === strpos( $catalog_html, 'wenfeng-zmxs' ) || false === strpos( $catalog_html, '志莽' ) ) {
	fwrite( STDERR, "settings catalog fixture dropped wenfeng-zmxs / 志莽.\n" );
	exit( 1 );
}
if ( false === strpos( $catalog_html, 'family=wenfeng-ibmps&amp;subset=zh-common' ) ) {
	fwrite( STDERR, "settings catalog fixture is not the ibmps zh-common URL.\n" );
	exit( 1 );
}
if ( false === strpos( $catalog_html, '前台会加载这一条。' ) ) {
	fwrite( STDERR, "confirmed ibmps preview lost the healthy hint.\n" );
	exit( 1 );
}
$license = '此中文网页字体由文风字体（Windfonts）免费提供，您可以自由引用，请务必保留此授权许可标注 https://wenfeng.org/license';
$ok_html = (string) file_get_contents( $out . '/settings-ok.html' );
foreach ( array( 'settings-catalog' => $catalog_html, 'settings-ok' => $ok_html ) as $name => $html ) {
	$note_at = strpos( $html, $license );
	$from    = ( false === $note_at ) ? 0 : $note_at;
	$pre_at  = strpos( $html, 'rel=&quot;preconnect&quot; href=&quot;https://cn.windfonts.com&quot; crossorigin', $from );
	if ( false === $pre_at ) {
		$pre_at = strpos( $html, 'rel="preconnect" href="https://cn.windfonts.com" crossorigin', $from );
	}
	$css_at = strpos( $html, 'family=wenfeng-ibmps&amp;subset=zh-common', $from );
	$attr_ok = false !== strpos( $html, 'data-windfonts-license=&quot;https://wenfeng.org/license&quot;', $from )
		|| false !== strpos( $html, 'data-windfonts-license="https://wenfeng.org/license"', $from );
	if ( false === $note_at || false === $pre_at || false === $css_at || ! $attr_ok || $note_at > $pre_at || $pre_at > $css_at ) {
		fwrite( STDERR, $name . " embed is missing the license note, preconnect, or data-windfonts-license on the stylesheet.\n" );
		exit( 1 );
	}
}
if ( false === strpos( $missing_html, '这条地址打不开，前台不会加载。' ) ) {
	fwrite( STDERR, "missing stylesheet fixture lost the warning.\n" );
	exit( 1 );
}
if ( false !== strpos( $missing_html, '前台会加载这一条。' ) ) {
	fwrite( STDERR, "missing stylesheet fixture still says the front will load it.\n" );
	exit( 1 );
}
$packages_html = (string) file_get_contents( $out . '/packages-one.html' );
if ( false !== strpos( $packages_html, 'confirm(' ) || false !== strpos( $packages_html, 'onclick=' ) ) {
	fwrite( STDERR, "packages fixture still asks the browser to confirm delete.\n" );
	exit( 1 );
}
if ( false === strpos( $packages_html, 'wenpai-gate' ) || false === strpos( $packages_html, 'data-wenpai-need-apply' ) || false === strpos( $packages_html, 'disabled' ) ) {
	fwrite( STDERR, "packages fixture is missing the delete gate.\n" );
	exit( 1 );
}
if ( false === strpos( $packages_html, '删除后本站不再提供这份字体。我已核对。' ) ) {
	fwrite( STDERR, "packages fixture lost the delete gate copy.\n" );
	exit( 1 );
}
if ( false === strpos( $packages_html, 'https://cn.windfonts.com/fonts-packages/ibmps/preview/card.webp' ) ) {
	fwrite( STDERR, "package specimen did not use the CDN card image.\n" );
	exit( 1 );
}
if ( false !== strpos( $packages_html, 'https://cn.windfonts.com/fonts-packages/ibmps/preview/preview.webp' ) ) {
	fwrite( STDERR, "package specimen still uses the short preview image.\n" );
	exit( 1 );
}
if ( false === strpos( $packages_html, 'data-fallback="https://cn.windfonts.com/fonts-packages/ibmps/preview/card.png"' ) ) {
	fwrite( STDERR, "package specimen did not keep a png fallback.\n" );
	exit( 1 );
}
$admin_css = (string) file_get_contents( $root . '/assets/css/wpfonts-admin.css' );
if ( false === strpos( $admin_css, '.wenpai-app .wpfonts-preview .wpfonts-specimen' ) || false === strpos( $admin_css, 'max-width: none' ) || false === strpos( $admin_css, 'object-fit: contain' ) ) {
	fwrite( STDERR, "package specimen CSS does not show the full-width card strip.\n" );
	exit( 1 );
}
// The catalog thumb shows the full banner at 64px tall; nothing in the
// admin stylesheet may crop a specimen with object-fit: cover.
if ( false === strpos( $admin_css, '.wenpai-app .wpfonts-catalog-list .wpfonts-specimen' ) || false === strpos( $admin_css, 'height: 64px' ) || false !== strpos( $admin_css, 'object-fit: cover' ) ) {
	fwrite( STDERR, "catalog specimen thumb CSS missing or cropping.\n" );
	exit( 1 );
}
if ( 1 !== substr_count( $packages_html, 'class="wpfonts-specimen"' ) ) {
	fwrite( STDERR, "package detail should show one card specimen.\n" );
	exit( 1 );
}
if ( false !== strpos( $packages_html, 'fontpreview.webp' ) || false !== strpos( $packages_html, 'fontpreview.png' ) || false !== strpos( $packages_html, 'fontPreview.webp' ) || false !== strpos( $packages_html, 'fontPreview.png' ) || false !== strpos( $packages_html, 'wpfonts-font-preview' ) ) {
	fwrite( STDERR, "package detail still renders fontpreview.\n" );
	exit( 1 );
}
if ( false === strpos( $packages_html, 'wpfonts-specimen-fallback" hidden' ) && false === strpos( $packages_html, 'wpfonts-specimen-fallback" hidden="hidden"' ) ) {
	fwrite( STDERR, "live pangram was not hidden behind the CDN specimen.\n" );
	exit( 1 );
}
if ( false === strpos( $packages_html, '字形预览' ) || false === strpos( $packages_html, 'data-family="IBM Plex Sans SC"' ) ) {
	fwrite( STDERR, "package specimen did not use the package font-family.\n" );
	exit( 1 );
}
if ( false === strpos( $packages_html, 'font-family: &quot;IBM Plex Sans SC&quot;, sans-serif' ) && false === strpos( $packages_html, 'font-family: "IBM Plex Sans SC", sans-serif' ) ) {
	fwrite( STDERR, "package specimen style did not name the package family.\n" );
	exit( 1 );
}
if ( false === strpos( $catalog_html, 'src="https://cn.windfonts.com/fonts-packages/ibmps/preview/card.webp"' ) ) {
	fwrite( STDERR, "catalog card did not use the CDN card image.\n" );
	exit( 1 );
}
if ( false !== strpos( $catalog_html, 'src="https://cn.windfonts.com/fonts-packages/ibmps/preview/fontpreview.webp"' ) || false !== strpos( $catalog_html, 'src="https://cn.windfonts.com/fonts-packages/975yt/preview/fontpreview.webp"' ) ) {
	fwrite( STDERR, "catalog card rendered fontpreview.\n" );
	exit( 1 );
}
if ( false === strpos( $catalog_html, 'fontPreviewUrl' ) || false === strpos( $catalog_html, 'fontpreview.webp' ) ) {
	fwrite( STDERR, "catalog row dropped fontPreviewUrl.\n" );
	exit( 1 );
}
if ( false === strpos( $catalog_html, 'https://cn.windfonts.com/fonts-packages/975yt/preview/card.webp' ) ) {
	fwrite( STDERR, "catalog card omitted a second family specimen.\n" );
	exit( 1 );
}
if ( false === strpos( $catalog_html, '字形预览' ) || false === strpos( $catalog_html, 'data-css-face="windfonts-ibmps"' ) ) {
	fwrite( STDERR, "catalog checkbox did not preview the confirmed CSS face.\n" );
	exit( 1 );
}
if ( false === strpos( $catalog_html, '链接文字（不加载字体）' ) ) {
	fwrite( STDERR, "style link preview was not labeled as link text.\n" );
	exit( 1 );
}
$simple_html = (string) file_get_contents( $out . '/settings-simple.html' );
// Simple keeps the API key (the enabler) and the manual font name; the
// catalog picker, region, subset and project slug are advanced-only.
if ( false === strpos( $simple_html, 'id="wpfonts-api-key"' ) || false !== strpos( $simple_html, 'wpfonts-project' ) ) {
	fwrite( STDERR, "settings simple mode lost the API key field or kept the project field.\n" );
	exit( 1 );
}
foreach ( array( 'region', 'subset', 'families' ) as $advanced_only ) {
	if ( false !== strpos( $simple_html, 'name="wpfonts_settings[' . $advanced_only . ']"' ) || false !== strpos( $simple_html, 'data-wenpai-field="' . $advanced_only . '"' ) ) {
		fwrite( STDERR, "settings simple mode still renders the advanced-only field {$advanced_only}.\n" );
		exit( 1 );
	}
}
foreach ( array( 'family', 'cdn_enabled' ) as $simple_field ) {
	if ( false === strpos( $simple_html, 'wpfonts_settings[' . $simple_field . ']' ) ) {
		fwrite( STDERR, "settings simple mode lost the field {$simple_field}.\n" );
		exit( 1 );
	}
}
if ( false !== strpos( $simple_html, 'id="wpfonts-catalog"' ) ) {
	fwrite( STDERR, "settings simple mode still renders the catalog picker.\n" );
	exit( 1 );
}
$version_label = 'WPFonts ' . WPFONTS_VERSION;
$docs_link     = 'href="https://wpcy.com/fonts" target="_blank" rel="noopener noreferrer">使用文档';
foreach ( glob( $out . '/*.html' ) as $fixture_path ) {
	$fixture_html = (string) file_get_contents( $fixture_path );
	$fixture_name = basename( $fixture_path );
	if ( false === strpos( $fixture_html, '<span class="wenpai-name">文派字库</span>' ) ) {
		fwrite( STDERR, $fixture_name . " lost the shell brand 文派字库.\n" );
		exit( 1 );
	}
	if ( false === strpos( $fixture_html, 'wenpai-app--bare-icons' ) ) {
		fwrite( STDERR, $fixture_name . " missing 0.15.0 bare row icon shell class.\n" );
		exit( 1 );
	}
	if ( 1 !== substr_count( $fixture_html, 'href="https://wpcy.com/support"' ) ) {
		fwrite( STDERR, $fixture_name . " feedback link is not https://wpcy.com/support.\n" );
		exit( 1 );
	}
	if ( false !== strpos( $fixture_html, 'github.com/WenPai-org/wpfonts/issues' ) ) {
		fwrite( STDERR, $fixture_name . " still links feedback to GitHub issues.\n" );
		exit( 1 );
	}
	$docs_count = preg_match_all( '#href="https://wpcy\.com/fonts(?:\?[^"]*)?" target="_blank" rel="noopener noreferrer">使用文档#', $fixture_html );
	if ( 1 !== substr_count( $fixture_html, $version_label ) || 1 !== $docs_count ) {
		fwrite( STDERR, $fixture_name . " footer is not the plugin name, version, and one docs link.\n" );
		exit( 1 );
	}
	if ( false !== strpos( $fixture_html, 'href="https://wenfeng.org"' ) ) {
		fwrite( STDERR, $fixture_name . " footer still uses the 文风 marketing link.\n" );
		exit( 1 );
	}
	// 字体包 lives in the 工具 subnav now, so only tools/packages fixtures
	// carry its tab link; every screen must still have no 服务 tab.
	$is_tools = 0 === strpos( $fixture_name, 'tools-' ) || 0 === strpos( $fixture_name, 'packages-' );
	if ( ( $is_tools && false === strpos( $fixture_html, '>字体包</a>' ) ) || false !== strpos( $fixture_html, '>服务</a>' ) ) {
		fwrite( STDERR, $fixture_name . " packages tab must stay, and there must be no 服务 tab.\n" );
		exit( 1 );
	}
}
$help_html = (string) file_get_contents( $out . '/help.html' );
foreach ( array( '编辑器与排版', '使用范围', '环境与支持信息', '复制环境信息' ) as $help_landmark ) {
	if ( false === strpos( $help_html, $help_landmark ) ) {
		fwrite( STDERR, "help.html missing landmark: {$help_landmark}.\n" );
		exit( 1 );
	}
}
