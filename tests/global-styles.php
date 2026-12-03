<?php
/**
 * User Global Styles sync. No WordPress, no theme.json writes.
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

require __DIR__ . '/global-styles/stubs.php';

require dirname( __DIR__ ) . '/includes/class-wpfonts-link.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-packages.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-catalog.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-settings.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-library.php';
require dirname( __DIR__ ) . '/includes/class-wpfonts-global-styles.php';

require __DIR__ . '/global-styles/merge-tests.php';
require __DIR__ . '/global-styles/sync-tests.php';

$gs_src      = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/includes/class-wpfonts-global-styles.php' ), glob( dirname( __DIR__ ) . '/includes/global-styles/*.php' ) ?: array() ) ) );
$library_src = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/includes/class-wpfonts-library.php' ), glob( dirname( __DIR__ ) . '/includes/library/*.php' ) ?: array() ) ) );
$main_src    = file_get_contents( dirname( __DIR__ ) . '/wpfonts.php' );
$admin_src   = implode( "\n", array_map( 'file_get_contents', array_merge( array( dirname( __DIR__ ) . '/includes/class-wpfonts-admin.php' ), glob( dirname( __DIR__ ) . '/includes/admin/*.php' ) ?: array() ) ) );
$uninstall   = file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
$assert( false === strpos( $gs_src, 'file_put_contents' ), 'global styles helper writes a file' );
$assert( false === strpos( $gs_src, 'theme.json' ), 'global styles helper mentions theme.json' );
$assert( false === strpos( $gs_src, 'get_stylesheet_directory' ), 'global styles helper touches the theme directory' );
$assert( false !== strpos( $gs_src, 'wp_global_styles' ), 'global styles helper does not use the user post type' );
$assert( false !== strpos( $gs_src, 'WP_Theme_JSON_Resolver' ), 'global styles helper does not use the resolver' );
$assert( false === strpos( $library_src, 'wp_global_styles' ), 'library started writing global styles' );
$assert( false !== strpos( $main_src, 'class-wpfonts-global-styles.php' ), 'main file does not load the sync helper' );
$assert( false !== strpos( $admin_src, '已启用的文风字体包和确认能打开的文风云会出现在全站样式里' ), 'help copy drifted' );
$assert( false === strpos( $admin_src, '全站样式由字体库安装写入' ), 'help still says Font Library install is required' );
$assert( false === strpos( $admin_src, '全站安装请用字体库' ), 'admin still sends people to install for site-wide type' );
$assert( false !== strpos( $uninstall, 'wpfonts_gs_slugs' ), 'uninstall leaves the owned-slug option' );
$assert( false === strpos( $uninstall, 'wp_global_styles' ), 'uninstall touches Global Styles' );

$hooked = array();
foreach ( $GLOBALS['wpfonts_actions'] as $action ) {
	$hooked[] = $action[0];
}
foreach ( array( 'init', 'update_option_wpfonts_packages', 'update_option_wpfonts_settings', 'add_option_wpfonts_packages', 'delete_option_wpfonts_settings' ) as $hook ) {
	$assert( in_array( $hook, $hooked, true ), 'missing hook ' . $hook );
}

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: enabled packages and a confirmed cloud face sync into user Global Styles, and unrelated entries stay.\n";
