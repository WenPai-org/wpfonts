<?php
/**
 * Render admin HTML fixtures without WordPress.
 *
 * Usage: php tests/render-fixtures.php
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly.\n" );
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPFONTS_FIXTURE', true );

require __DIR__ . '/render-fixtures/stubs.php';

$root = dirname( __DIR__ );
define( 'WPFONTS_VERSION', '1.3.0' );
define( 'WPFONTS_DIR_PATH', $root . '/' );
define( 'WPFONTS_DIR_URL', 'https://example.test/wp-content/plugins/wpfonts/' );
define( 'WPFONTS_BASENAME', 'wpfonts/wpfonts.php' );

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

/**
 * Wrap a rendered screen in a standalone document.
 *
 * @param string $title Document title.
 * @param string $body  Screen HTML.
 * @return string
 */
function wpfonts_fixture_document( $title, $body ) {
	$css = '../../lib/wenpai-admin-ui/css/';
	$js  = '../../lib/wenpai-admin-ui/js/wenpai-admin.js';
	return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
		. esc_html( $title )
		. '</title><link rel="stylesheet" href="' . $css . 'wenpai-tokens.css"><link rel="stylesheet" href="' . $css . 'wenpai-admin.css"><link rel="stylesheet" href="' . $css . 'wenpai-admin-wp.css"><link rel="stylesheet" href="../../assets/css/wpfonts-admin.css"></head><body class="wenpai-ui-page wpfonts-admin"><div id="wpcontent"><div id="wpbody"><div id="wpbody-content">'
		. $body
		. '</div></div></div><script src="' . $js . '"></script><script src="../../assets/js/wpfonts-admin-parts/01-utils-and-glyphs.js"></script><script src="../../assets/js/wpfonts-admin-parts/02-catalog-render.js"></script><script src="../../assets/js/wpfonts-admin-parts/03-line-probe.js"></script><script src="../../assets/js/wpfonts-admin.js"></script></body></html>';
}

/**
 * A short directory page for settings fixtures.
 *
 * @return array
 */
function wpfonts_sample_catalog() {
	return array(
		'ok'        => true,
		'fonts'     => array(
			array(
				'name'       => 'IBM Plex 无衬线简体中文',
				'fontFamily' => 'wenfeng-ibmps',
			),
			array(
				'name'       => '975 圆体',
				'fontFamily' => 'wenfeng-975yt',
			),
			array(
				'name'       => 'Comfortaa',
				'fontFamily' => 'wenfeng-comfortaa',
			),
			array(
				'name'       => 'Cormorant',
				'fontFamily' => 'wenfeng-cormorant',
			),
			array(
				'name'       => 'Cuprum',
				'fontFamily' => 'wenfeng-cuprum',
			),
			array(
				'name'       => '钟齐志莽行书',
				'fontFamily' => 'wenfeng-zhi-mang-xing',
			),
		),
		'page'      => 1,
		'pageTotal' => 43,
		'total'     => 853,
	);
}

/**
 * Render one screen.
 *
 * @param array      $options Options.
 * @param string     $tab Tab.
 * @param string     $mode Mode.
 * @param array|null $catalog Catalog payload, or null for the sample page.
 * @return string
 */
function wpfonts_render_screen( array $options, $tab, $mode, $catalog = null, $section = '' ) {
	$GLOBALS['fixture_options']         = $options;
	$GLOBALS['wpfonts_catalog_fixture'] = is_array( $catalog ) ? $catalog : wpfonts_sample_catalog();
	$_GET                               = array(
		'page' => 'wpfonts',
		'tab'  => $tab,
		'mode' => $mode,
	);
	if ( '' !== $section ) {
		$_GET['section'] = $section;
	}
	ob_start();
	WPFonts_Admin::render();
	return (string) ob_get_clean();
}

require __DIR__ . '/render-fixtures/screens.php';
require __DIR__ . '/render-fixtures/assertions.php';
