<?php
/**
 * Wave 55 M-250 modularity verification for wpfonts final <=500L clearance.
 *
 * @package WPFonts
 */

$root     = dirname( __DIR__ );
$failures = array();

$check = static function ( $cond, $msg ) use ( &$failures ) {
	if ( ! $cond ) {
		$failures[] = $msg;
	}
};

$entry = $root . '/assets/js/wpfonts-admin.js';
$parts = glob( $root . '/assets/js/wpfonts-admin-parts/*.js' );
$parts = is_array( $parts ) ? $parts : array();
sort( $parts );

$check( is_file( $entry ), 'Missing assets/js/wpfonts-admin.js' );
$check( count( $parts ) >= 2, 'Expected >= 2 part scripts under assets/js/wpfonts-admin-parts/' );

$js_files = array_merge( array( $entry ), $parts );
foreach ( $js_files as $abs ) {
	$rel   = ltrim( str_replace( $root, '', $abs ), '/' );
	$lines = count( file( $abs ) );
	$check( $lines <= 400, "{$rel} exceeds 400 lines ({$lines}L)" );
	$src = (string) file_get_contents( $abs );
	$check( 0 === preg_match( '/^\s*(?:import|export)\b/m', $src ), "Forbidden ES import/export in {$rel}" );
	$out  = array();
	$code = 0;
	exec( 'node --check ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
	$check( 0 === $code, sprintf( 'node --check failed for %s: %s', $rel, implode( ' ', $out ) ) );
}

$hooks = $root . '/includes/admin/trait-wpfonts-admin-hooks.php';
$check( is_file( $hooks ), 'Missing includes/admin/trait-wpfonts-admin-hooks.php' );
$hooks_lines = count( file( $hooks ) );
$check( $hooks_lines <= 500, "trait-wpfonts-admin-hooks.php exceeds 500 lines ({$hooks_lines}L)" );
$hooks_out  = array();
$hooks_code = 0;
exec( 'php -l ' . escapeshellarg( $hooks ) . ' 2>&1', $hooks_out, $hooks_code );
$check( 0 === $hooks_code, 'php -l failed for trait-wpfonts-admin-hooks.php' );

$hooks_src = (string) file_get_contents( $hooks );
$check( false !== strpos( $hooks_src, "'wpfonts-admin-part-01'" ), 'Missing wpfonts-admin-part-01 registration' );
$check( false !== strpos( $hooks_src, "'wpfonts-admin-part-02'" ), 'Missing wpfonts-admin-part-02 registration' );
$check( false !== strpos( $hooks_src, "array( 'wpfonts-admin-part-01', 'wpfonts-admin-part-02' )" ), 'wpfonts-admin missing ordered part dependencies' );
$check( false !== strpos( $hooks_src, "wp_localize_script(\n\t\t\t\t'wpfonts-admin'," ), 'wp_localize_script for wpfonts-admin drifted' );

// Verify 0 non-vendor non-test .php/.js files >500L across includes/ and assets/.
foreach ( array( 'includes', 'assets' ) as $dir ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir ) );
	foreach ( $it as $file_info ) {
		if ( ! $file_info->isFile() ) {
			continue;
		}
		$ext = $file_info->getExtension();
		if ( 'php' !== $ext && 'js' !== $ext ) {
			continue;
		}
		$abs   = $file_info->getPathname();
		$lines = count( file( $abs ) );
		if ( $lines > 500 ) {
			$rel = ltrim( str_replace( $root, '', $abs ), '/' );
			$check( false, "File {$rel} exceeds 500 lines ({$lines}L)" );
		}
	}
}

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo sprintf(
	"PASS: M-250 wpfonts-admin.js modularized (%d parts, %d JS files checked, 0 files >500L across includes/ and assets/).\n",
	count( $parts ),
	count( $js_files )
);
