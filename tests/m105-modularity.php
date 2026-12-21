<?php
/**
 * Wave 27 M-105 modularity verification:
 * - php -l syntax check on all 3 main classes and all new Trait files
 * - line limits (main classes <= 250L, all Trait files <= 500L)
 * - standalone require_once loading without Composer autoload
 * - Reflection verification of key public/protected/private methods and traits
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

$root = dirname( __DIR__ );

$main_files = array(
	'includes/class-wpfonts-admin.php',
	'includes/class-wpfonts-packages.php',
	'includes/class-wpfonts-catalog.php',
);

$trait_dirs = array(
	'includes/admin',
	'includes/packages',
	'includes/catalog',
);

$failures = array();

$check_lint = static function ( $abs, $rel ) use ( &$failures ) {
	$out  = array();
	$code = 0;
	exec( 'php -l ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
	if ( 0 !== $code ) {
		$failures[] = sprintf( 'php -l failed for %s: %s', $rel, implode( ' ', $out ) );
	}
};

foreach ( $main_files as $rel ) {
	$abs = $root . '/' . $rel;
	if ( ! is_file( $abs ) ) {
		$failures[] = "Missing main file: {$rel}";
		continue;
	}
	$lines = count( file( $abs ) );
	if ( $lines > 250 ) {
		$failures[] = "Main file {$rel} exceeds 250 lines ({$lines}L)";
	}
	$check_lint( $abs, $rel );
}

$trait_count = 0;
foreach ( $trait_dirs as $dir_rel ) {
	$dir_abs = $root . '/' . $dir_rel;
	$files   = glob( $dir_abs . '/*.php' );
	if ( ! is_array( $files ) || count( $files ) < 3 ) {
		$failures[] = "Expected >= 3 Trait files under {$dir_rel}";
		continue;
	}
	sort( $files );
	foreach ( $files as $abs ) {
		++$trait_count;
		$rel   = ltrim( str_replace( $root, '', $abs ), '/' );
		$lines = count( file( $abs ) );
		if ( $lines > 500 ) {
			$failures[] = "Trait file {$rel} exceeds 500 lines ({$lines}L)";
		}
		$check_lint( $abs, $rel );
	}
}

if ( ! defined( 'WPFONTS_BASENAME' ) ) {
	define( 'WPFONTS_BASENAME', 'wpfonts/wpfonts.php' );
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
}

require_once $root . '/includes/class-wpfonts-admin.php';
require_once $root . '/includes/class-wpfonts-packages.php';
require_once $root . '/includes/class-wpfonts-catalog.php';

$expected_methods = array(
	'WPFonts_Admin'    => array(
		'init',
		'register_menu',
		'filter_wpcy_service_status',
		'register_settings',
		'enqueue',
		'register_plugin_links',
		'saved_label',
		'recheck',
		'ajax_catalog',
		'render',
		'cdn_notice',
		'install_package',
		'toggle_package',
		'delete_package',
		'export_migration',
		'import_migration',
		'render_overview',
		'render_settings',
		'render_tools',
		'render_help',
		'render_catalog_field',
		'render_packages_body',
	),
	'WPFonts_Packages' => array(
		'all',
		'presence',
		'slug_from_filename',
		'catalog_family',
		'package_slug_base',
		'metadata_catalog_family',
		'display_name_from_metadata',
		'resolve_display_name',
		'healed_display_name',
		'title_from_css',
		'metadata_from_directory',
		'unique_slug',
		'clean_id',
		'is_safe_rel',
		'locate_stylesheet',
		'has_woff2',
		'rewrite_css',
		'rewrite_family_css',
		'family_from_css',
		'enqueue_styles',
		'health',
		'enqueue_admin_previews',
		'install_uploaded_file',
		'install_local_zip',
		'set_enabled',
		'find',
		'delete',
	),
	'WPFonts_Catalog'  => array(
		'read',
		'refresh',
		'parse_body',
		'cron_schedules',
		'ensure_schedule',
		'activate',
		'deactivate',
		'run_cron',
		'has_snapshot',
		'stored_fonts',
		'editor_list',
		'maybe_bootstrap',
		'run_bootstrap',
		'allowlist_path',
		'snapshot_path',
		'fetch_all',
		'load_snapshot',
		'save_snapshot',
		'clean_rows',
		'shield',
		'filter_fonts',
	),
);

foreach ( $expected_methods as $class_name => $methods ) {
	if ( ! class_exists( $class_name, false ) ) {
		$failures[] = "Class {$class_name} not loaded";
		continue;
	}
	$ref = new ReflectionClass( $class_name );
	if ( count( $ref->getTraitNames() ) < 3 ) {
		$failures[] = "Class {$class_name} expected >= 3 traits";
	}
	foreach ( $methods as $method ) {
		if ( ! $ref->hasMethod( $method ) ) {
			$failures[] = "Missing method {$class_name}::{$method}()";
		}
	}
}

$expected_allowlist = $root . '/data/catalog-allowlist.json';
if ( WPFonts_Catalog::allowlist_path() !== $expected_allowlist ) {
	$failures[] = 'WPFonts_Catalog::allowlist_path() mismatch: ' . WPFonts_Catalog::allowlist_path();
}

if ( ! empty( $failures ) ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "OK: M-105 modularity passed (3 main classes <= 250L, {$trait_count} traits <= 500L, all methods reflected).\n";
