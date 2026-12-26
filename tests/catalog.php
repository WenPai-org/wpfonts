<?php
/**
 * Font catalog parsing, cache, and failure. No WordPress, no network.
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

require __DIR__ . '/catalog/stubs.php';

require dirname( __DIR__ ) . '/includes/class-wpfonts-link.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-catalog.php';

require __DIR__ . '/catalog/parse-tests.php';
require __DIR__ . '/catalog/refresh-tests.php';

$admin     = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/includes/class-wpfonts-admin.php' ), glob( dirname( __DIR__ ) . '/includes/admin/*.php' ) ?: array() ) ) );
$js        = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/assets/js/wpfonts-admin.js' ), glob( dirname( __DIR__ ) . '/assets/js/wpfonts-admin-parts/*.js' ) ?: array() ) ) );
$embed     = file_get_contents( dirname( __DIR__ ) . '/includes/class-wpfonts-embed.php' );
$link      = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/includes/class-wpfonts-link.php' ), glob( dirname( __DIR__ ) . '/includes/link/*.php' ) ?: array() ) ) );
$main      = file_get_contents( dirname( __DIR__ ) . '/wpfonts.php' );
$uninstall    = file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
$settings_src = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/includes/class-wpfonts-settings.php' ), glob( dirname( __DIR__ ) . '/includes/settings/*.php' ) ?: array() ) ) );
$assert( false === strpos( $settings_src, 'catalog-allowlist' ), 'manual family save consults the catalog allowlist' );
$assert( false === strpos( $settings_src, 'ALLOWLIST_RELATIVE' ), 'manual family save consults the storefront allowlist' );
$assert( false !== strpos( $admin, 'name="wpfonts_settings[family]"' ), 'manual family field missing' );
$assert( false === strpos( $embed, 'WPFonts_Catalog' ), 'front embed references the catalog' );
$assert( false === strpos( $embed, '/api/fonts' ), 'front embed references the catalog URL' );
$assert( false === strpos( $link, '/api/fonts' ), 'allowlist link references the catalog URL' );
$assert( false === strpos( $admin, 'wp_ajax_nopriv_wpfonts_catalog' ), 'catalog AJAX is open to logged-out users' );
$assert( false !== strpos( $admin, 'wp_ajax_wpfonts_catalog' ), 'catalog AJAX hook missing' );
$assert( 1 === substr_count( $admin, 'WPFonts_Catalog::refresh' ), 'directory refresh is not limited to the button endpoint' );
$assert( false !== strpos( $admin, 'WPFonts_Catalog::read(' ), 'settings screen does not read the snapshot' );
$assert( false !== strpos( $admin, '更新字体目录' ), 'refresh button copy drifted' );
$assert( false !== strpos( $admin, '正在更新字体目录' ), 'refresh progress copy drifted' );
$assert( false !== strpos( $admin, '字体目录已更新。' ), 'refresh success copy drifted' );
$assert( false !== strpos( $admin, '暂时更新不了，仍显示上次保存的目录。稍后再试。' ), 'stale refresh copy drifted' );
$assert( false !== strpos( $admin, '暂时读不到字体目录。你可以手动填写字体名，稍后再试。' ), 'missing snapshot copy drifted' );
$assert( false !== strpos( $admin, '还没有字体目录。可点「更新字体目录」再试，或先手填字体名。' ), 'empty catalog one-liner drifted' );
$assert( false !== strpos( $admin, '字体目录' ), 'help card title drifted' );
$assert( false !== strpos( $admin, '目录保存在本站，每月自动更新一次；在设置里也可手动刷新。选中的字体会写入字体名。' ), 'help card body drifted' );
$assert( false !== strpos( $admin, '从下方勾选所需文风字体，或在「字体名」里手动填写。' ), 'catalog help copy drifted' );
$assert( false === strpos( $admin, '去控制台上传' ), 'admin offered a console upload' );
$assert( false !== strpos( $js, 'selected[target.value] = true' ), 'picking a font does not keep that family in the multi-face selection' );
$assert( false === strpos( $js, 'normalizedName' ), 'catalog script reads normalizedName' );
$assert( false !== strpos( $js, 'data-css-face' ), 'catalog script ignores a confirmed CSS face' );
$assert( false !== strpos( $js, '字形预览' ), 'catalog script does not label glyph preview' );
$assert( false !== strpos( $admin, '字形预览' ), 'catalog screen does not label glyph preview' );
$assert( false !== strpos( $admin, '链接文字（不加载字体）' ), 'link preview is not labeled as link text' );
$assert( false !== strpos( $admin, 'cardPreviewUrl' ), 'catalog rows are not given a card preview' );
$assert( false !== strpos( $js, 'fonts-packages' ), 'catalog script does not render the CDN specimen' );
$assert( false !== strpos( $js, 'body.append("refresh", "1")' ), 'refresh button does not post refresh=1' );
$assert( false !== strpos( $js, 'data-updating' ), 'refresh progress attribute missing' );
$assert( false !== strpos( $js, 'data-stale' ), 'stale refresh attribute missing' );
$catalog_src = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/includes/class-wpfonts-catalog.php' ), glob( dirname( __DIR__ ) . '/includes/catalog/*.php' ) ?: array() ) ) );
$assert( false === strpos( $catalog_src, 'cardPreviewUrl' ), 'snapshot started storing preview URLs' );
$assert( false !== strpos( $catalog_src, "const CRON_HOOK = 'wpfonts_catalog_refresh'" ), 'cron hook name drifted' );
$assert( false !== strpos( $main, 'WPFonts_Catalog::CRON_HOOK' ), 'cron hook is not registered' );
$assert( false !== strpos( $main, "'WPFonts_Catalog', 'run_cron'" ), 'cron callback is not registered' );
$assert( false !== strpos( $main, "'WPFonts_Catalog', 'run_bootstrap'" ), 'bootstrap callback is not registered' );
$assert( false !== strpos( $catalog_src, "const BOOTSTRAP_HOOK = 'wpfonts_catalog_bootstrap'" ), 'bootstrap hook name drifted' );
$assert( false !== strpos( $main, 'register_activation_hook' ), 'activation does not schedule the catalog' );
$assert( false !== strpos( $main, 'register_deactivation_hook' ), 'deactivation does not clear the catalog cron' );
$assert( false !== strpos( $main, 'cron_schedules' ), 'monthly schedule filter missing' );
$assert( false !== strpos( $uninstall, 'wpfonts/catalog.json' ), 'uninstall does not delete the snapshot' );
$assert( false !== strpos( $uninstall, 'wpfonts_catalog_refresh' ), 'uninstall does not clear the catalog cron' );
$assert( false !== strpos( $uninstall, 'wpfonts_catalog_bootstrap' ), 'uninstall does not clear the bootstrap cron' );

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: catalog keeps fontFamily in a local JSON snapshot, skips HTTP on read, and does not replace a good snapshot with a failure.\n";
