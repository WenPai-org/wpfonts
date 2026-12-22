<?php
/**
 * Wave 2 W2-11 release finalization and POT completeness regression tests.
 *
 * Asserts:
 * 1. Triple-consistent 1.3.0 version (header, WPFONTS_VERSION, WPFonts_Updater::VERSION, readme.txt Stable tag)
 *    and pure Chinese Plugin Name (`文派字库`) + PHP 7.4 / WP 6.5 / Update URI / Domain Path headers.
 * 2. Top Changelog section in readme.txt is `= 1.3.0 =` with zero `2.0.0-rc.22` remnants across
 *    runtime PHP, readme.txt, fixtures/admin/*.html, and languages/wpfonts.pot.
 * 3. `languages/wpfonts.pot` exists, is non-empty, declares `Project-Id-Version` with `1.3.0` and
 *    `X-Domain: wpfonts`, and covers >= 420 non-empty gettext `msgid` entries.
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

$root     = dirname( __DIR__ );
$failures = array();
$checks   = 0;

$assert = static function ( $cond, $msg ) use ( &$failures, &$checks ) {
	++$checks;
	if ( ! $cond ) {
		$failures[] = $msg;
	}
};

$main_php    = (string) file_get_contents( $root . '/wpfonts.php' );
$updater_php = (string) file_get_contents( $root . '/includes/class-wpfonts-updater.php' );
$readme_txt  = (string) file_get_contents( $root . '/readme.txt' );
$pot_path    = $root . '/languages/wpfonts.pot';

// 1. Plugin header, version constants, and readme.txt Stable tag / Changelog parity.
$assert( 1 === preg_match( '/^ \* Plugin Name:\s*文派字库$/m', $main_php ), 'Plugin Name header must be pure Chinese 文派字库.' );
$assert( 1 === preg_match( '/^ \* Version:\s*1\.3\.0$/m', $main_php ), 'Plugin header Version must be 1.3.0.' );
$assert( 1 === preg_match( '/^ \* Requires at least:\s*6\.5$/m', $main_php ), 'Requires at least header must be 6.5.' );
$assert( 1 === preg_match( '/^ \* Requires PHP:\s*7\.4$/m', $main_php ), 'Requires PHP header must be 7.4.' );
$assert( 1 === preg_match( '/^ \* Text Domain:\s*wpfonts$/m', $main_php ), 'Text Domain header must be wpfonts.' );
$assert( 1 === preg_match( '/^ \* Domain Path:\s*\/languages$/m', $main_php ), 'Domain Path header must be /languages.' );
$assert( 1 === preg_match( '/^ \* Update URI:\s*https:\/\/updates\.wenpai\.net$/m', $main_php ), 'Update URI header must be https://updates.wenpai.net.' );
$assert( false !== strpos( $main_php, "define( 'WPFONTS_VERSION', '1.3.0' );" ), 'WPFONTS_VERSION constant must be 1.3.0.' );
$assert( false !== strpos( $updater_php, "const VERSION = '1.3.0';" ), 'WPFonts_Updater::VERSION constant must be 1.3.0.' );

$assert( 1 === preg_match( '/^Stable tag:\s*1\.3\.0$/m', $readme_txt ), 'readme.txt Stable tag must be 1.3.0.' );
$assert( 1 === preg_match( '/^== Changelog ==\s+=\s*1\.3\.0\s*=/m', $readme_txt ), 'readme.txt top Changelog section must be = 1.3.0 =.' );
$assert( 1 === preg_match_all( '/^=\s*1\.3\.0\s*=$/m', $readme_txt ), 'readme.txt must not duplicate = 1.3.0 = Changelog headings.' );
$assert( false === strpos( $main_php, '2.0.0-rc' ) && false === strpos( $readme_txt, '2.0.0-rc' ), 'wpfonts.php and readme.txt must not contain 2.0.0-rc remnants.' );

// 2. Rendered admin fixtures reflect WPFonts 1.3.0 footer.
$fixture_files = glob( $root . '/fixtures/admin/*.html' );
$fixture_files = is_array( $fixture_files ) ? $fixture_files : array();
$assert( count( $fixture_files ) >= 14, 'Expected at least 14 fixtures/admin/*.html files.' );
foreach ( $fixture_files as $fx_path ) {
	$fx_html = (string) file_get_contents( $fx_path );
	$fx_name = basename( $fx_path );
	$assert( false === strpos( $fx_html, '2.0.0-rc' ), "{$fx_name} still contains 2.0.0-rc version label." );
	$assert( false !== strpos( $fx_html, 'WPFonts 1.3.0' ), "{$fx_name} missing WPFonts 1.3.0 footer version." );
}

// 3. languages/wpfonts.pot non-empty, Project-Id-Version 1.3.0, and gettext coverage.
$assert( is_file( $pot_path ) && filesize( $pot_path ) > 10000, 'languages/wpfonts.pot must exist and be non-empty.' );
$pot_raw = is_file( $pot_path ) ? (string) file_get_contents( $pot_path ) : '';
$assert( 1 === preg_match( '/^"Project-Id-Version: [^\n]*1\.3\.0\\\\n"$/m', $pot_raw ), 'languages/wpfonts.pot Project-Id-Version must match 1.3.0.' );
$assert( false !== strpos( $pot_raw, '"X-Domain: wpfonts\n"' ), 'languages/wpfonts.pot must declare X-Domain: wpfonts.' );
$assert( false === strpos( $pot_raw, '2.0.0-rc' ), 'languages/wpfonts.pot must not contain 2.0.0-rc remnants.' );
$assert( false === strpos( $pot_raw, 'gapp-' ), 'languages/wpfonts.pot must not leak worktree directory slug.' );

$msgids = array();
if ( preg_match_all( '/^msgid\s+"((?:[^"\\\\]|\\\\.)*)"(?:\r?\n"(?:[^"\\\\]|\\\\.)*")*/m', $pot_raw, $matches ) ) {
	foreach ( $matches[0] as $block ) {
		$value = '';
		if ( preg_match_all( '/"((?:[^"\\\\]|\\\\.)*)"/', $block, $parts ) ) {
			$value = implode( '', $parts[1] );
		}
		if ( '' !== $value ) {
			$msgids[ $value ] = true;
		}
	}
}
$msgid_count = count( $msgids );
$assert( $msgid_count >= 420, "languages/wpfonts.pot expected >= 420 unique non-empty msgids, got {$msgid_count}." );
foreach ( array( '字库', '文派字库', '使用文档', '测试各线路延迟' ) as $expected_msgid ) {
	$assert( isset( $msgids[ $expected_msgid ] ), "languages/wpfonts.pot missing expected msgid: {$expected_msgid}." );
}

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

printf( "PASS: release 1.3.0 metadata parity and languages/wpfonts.pot (%d unique msgids, %d assertions).\n", $msgid_count, $checks );
