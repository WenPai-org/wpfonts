<?php
/**
 * Wave 30 M-121 modularity verification:
 * - php -l syntax check on all 6 main classes and all 12 new Trait files
 * - line limits (main classes <= 220L, all Trait files <= 500L)
 * - zero non-vendor >650L PHP files under includes/
 * - zero eval() across all touched/new files
 * - standalone require_once loading without Composer autoload
 * - Reflection verification of key methods and Traits on all 6 classes
 *
 * @package WPFonts
 */

$root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $root . '/' );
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

$main_files = array(
	'includes/class-wpfonts-link.php',
	'includes/class-wpfonts-library.php',
	'includes/class-wpfonts-settings.php',
	'includes/class-wpfonts-updater.php',
	'includes/class-wpfonts-global-styles.php',
	'includes/class-wpfonts-cjk.php',
);

$trait_dirs = array(
	'includes/link',
	'includes/library',
	'includes/settings',
	'includes/updater',
	'includes/global-styles',
	'includes/cjk',
);

$failures = array();

$check_file = static function ( $abs, $rel, $limit ) use ( &$failures ) {
	if ( ! is_file( $abs ) ) {
		$failures[] = "Missing file: {$rel}";
		return;
	}
	$lines = count( file( $abs ) );
	if ( $lines > $limit ) {
		$failures[] = "File {$rel} exceeds {$limit} lines ({$lines}L)";
	}
	$src = (string) file_get_contents( $abs );
	if ( 0 !== preg_match( '/\beval\s*\(/i', $src ) ) {
		$failures[] = "Forbidden eval() found in {$rel}";
	}
	$out  = array();
	$code = 0;
	exec( 'php -l ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
	if ( 0 !== $code ) {
		$failures[] = sprintf( 'php -l failed for %s: %s', $rel, implode( ' ', $out ) );
	}
};

foreach ( $main_files as $rel ) {
	$check_file( $root . '/' . $rel, $rel, 220 );
}

$trait_count = 0;
foreach ( $trait_dirs as $dir_rel ) {
	$files = glob( $root . '/' . $dir_rel . '/*.php' );
	if ( ! is_array( $files ) || count( $files ) < 2 ) {
		$failures[] = "Expected >= 2 Trait files under {$dir_rel}";
		continue;
	}
	sort( $files );
	foreach ( $files as $abs ) {
		++$trait_count;
		$rel = ltrim( str_replace( $root, '', $abs ), '/' );
		$check_file( $abs, $rel, 500 );
	}
}

// Verify zero >650L PHP files anywhere under includes/.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes' ) );
foreach ( $it as $file_info ) {
	if ( ! $file_info->isFile() || 'php' !== $file_info->getExtension() ) {
		continue;
	}
	$abs   = $file_info->getPathname();
	$lines = count( file( $abs ) );
	if ( $lines > 650 ) {
		$rel        = ltrim( str_replace( $root, '', $abs ), '/' );
		$failures[] = "PHP file {$rel} exceeds 650 lines ({$lines}L)";
	}
}

foreach ( $main_files as $rel ) {
	require_once $root . '/' . $rel;
}

$expected_methods = array(
	'WPFonts_Link'          => array(
		'region',
		'subset',
		'token',
		'host',
		'package_norm',
		'package_cdn_norm',
		'package_preview_url',
		'package_og_url',
		'package_specimen_urls',
		'project_slug',
		'family',
		'has_target',
		'stylesheet_url',
		'family_stylesheet_url',
		'front_stylesheets',
		'embed_snippet',
		'preconnect_origin',
		'embed_url',
		'probe_stylesheet',
		'probe_family',
		'interpret_stylesheet',
		'face_name',
		'is_allowlisted',
		'merge_public',
	),
	'WPFonts_Library'       => array(
		'init',
		'register',
		'catalog_label',
		'editor_packages',
		'packages_collection_args',
		'describe_packages',
		'cloud_collection_args',
		'confirmed_cloud_families',
		'package_families',
		'family_definition',
		'package_family_slug',
		'faces_from_css',
		'css_is_sliced',
		'package_is_sliced',
		'specimen_preview_url',
		'maybe_render_specimen',
		'specimen_svg',
		'css_stack',
		'plain_family',
	),
	'WPFonts_Settings'      => array(
		'system_codes',
		'defaults',
		'get',
		'system_enabled',
		'saved_faces',
		'confirmed_faces',
		'faces_signature',
		'normalize_face',
		'api_key',
		'has_key',
		'mask',
		'clean_secret',
		'register',
		'sanitize',
		'write',
		'recheck',
		'view_state',
		'refresh_css',
		'note',
		'pull_note',
		'clean_cjk_choice',
	),
	'WPFonts_Updater'       => array(
		'__construct',
		'check_update',
		'plugin_info',
		'purge_cache',
		'clear_cache',
		'normalize_update_assets',
	),
	'WPFonts_Global_Styles' => array(
		'init',
		'reconcile',
		'on_store_change',
		'on_settings',
		'settings_need_sync',
		'sync',
		'preset_from_definition',
		'merge_custom_families',
		'read_custom_families',
		'place_custom_families',
	),
	'WPFonts_CJK'           => array(
		'init',
		'clean_choice',
		'apply_settings',
		'choices',
		'css_family',
		'resolved',
		'overview',
		'filter_global_stylesheet',
		'rewrite_stylesheet',
		'append_family',
		'frontend_css',
		'compose_css',
		'has_font_family_overrides',
		'enqueue_front',
		'enqueue_editor',
	),
);

foreach ( $expected_methods as $class_name => $methods ) {
	if ( ! class_exists( $class_name, false ) ) {
		$failures[] = "Class {$class_name} not loaded";
		continue;
	}
	$ref = new ReflectionClass( $class_name );
	if ( count( $ref->getTraitNames() ) < 2 ) {
		$failures[] = "Class {$class_name} expected >= 2 traits";
	}
	foreach ( $methods as $method ) {
		if ( ! $ref->hasMethod( $method ) ) {
			$failures[] = "Missing method {$class_name}::{$method}()";
		}
	}
}

if ( ! empty( $failures ) ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "OK: M-121 modularity passed (6 main classes <= 220L, {$trait_count} traits <= 500L, zero >650L files under includes/, all methods reflected).\n";
