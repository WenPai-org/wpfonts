<?php
/**
 * Release audit regression tests for WPFonts (WF-01, WF-02, WF-04, P1-7 PUC cron, Stage 2 HOSTS preservation):
 * - WF-01 (P0): resolve_stylesheet_url() preserves all Latin & CJK characters when input contains `<` or `&lt;`
 * - WF-02 (P1): pre-extraction ZIP guard blocks `.html`, `.svg`, `.user.ini`, `.php*`, traversal, dotfiles, symlinks, and zip bombs
 * - WF-04 (P1): oversized subset URLs exceed MAX_SUBSET_URL_BYTES and fall back cleanly to static CDN CSS
 * - P1-7 (P1): uninstall.php, WPFonts_Catalog::deactivate(), and WPFonts_Catalog::ensure_schedule() clear legacy `puc_cron_check_updates-wpfonts`
 * - Stage 2 preservation: WPFonts_Link::HOSTS keeps `auto` (`cdn.windfonts.com`) and `pro` (`pro.windfonts.com`)
 *
 * Run: php tests/release-audit-20270102.php
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

$work = sys_get_temp_dir() . '/wpfonts-ra-' . uniqid( '', true );
mkdir( $work . '/uploads', 0755, true );

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WP_UNINSTALL_PLUGIN', 'wpfonts/wpfonts.php' );

$GLOBALS['__wpf_ra_cleared_hooks'] = array();
$GLOBALS['__wpf_ra_scheduled']     = array(
	'puc_cron_check_updates-wpfonts' => time() + 600,
	'wpfonts_catalog_refresh'        => time() + 3600,
);
$GLOBALS['__wpf_ra_upload']        = array(
	'basedir' => $work . '/uploads',
	'baseurl' => 'https://example.test/wp-content/uploads',
	'error'   => false,
);

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $t, $d = '' ) { unset( $d ); return (string) $t; }
function is_admin() { return true; }
function wp_doing_cron() { return false; }
function is_multisite() { return false; }
function wp_upload_dir() { return $GLOBALS['__wpf_ra_upload']; }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['__wpf_ra_scheduled'][ $hook ] ) ? $GLOBALS['__wpf_ra_scheduled'][ $hook ] : false;
}
function wp_schedule_event( $ts, $rec, $hook ) {
	unset( $rec );
	$GLOBALS['__wpf_ra_scheduled'][ $hook ] = $ts;
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	$GLOBALS['__wpf_ra_cleared_hooks'][] = (string) $hook;
	unset( $GLOBALS['__wpf_ra_scheduled'][ $hook ] );
	return 1;
}
function delete_option( $k ) { unset( $k ); return true; }
function delete_transient( $k ) { unset( $k ); return true; }
function delete_site_transient( $k ) { unset( $k ); return true; }
function wp_delete_file( $p ) { if ( is_file( $p ) ) { @unlink( $p ); } }
function get_option( $k, $d = false ) { unset( $k ); return $d; }
function update_option( $k, $v, $a = null ) { unset( $k, $v, $a ); return true; }
function get_transient( $k ) { unset( $k ); return false; }
function set_transient( $k, $v, $t = 0 ) { unset( $k, $v, $t ); return true; }

require_once dirname( __DIR__ ) . '/includes/class-wpfonts-link.php';
require_once dirname( __DIR__ ) . '/includes/subset/class-wpfonts-precision-subset.php';
require_once dirname( __DIR__ ) . '/includes/class-wpfonts-packages.php';
require_once dirname( __DIR__ ) . '/includes/class-wpfonts-catalog.php';

$passed = 0;
$failed = 0;
$assert = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

// -----------------------------------------------------------------------------
// 1. WF-01 (P0): `<` / `&lt;` mixed Chinese & English must NOT truncate letters/CJK
// -----------------------------------------------------------------------------
$secret  = 'secret12345678'; // gitleaks:allow
$exp     = 1800000000;
$sample  = '价格 &lt; 100 元：WenPai 文派字库测试 < Alpha';
$canon   = WPFonts_Precision_Subset::canonicalize( $sample, true );
$exp_sig = WPFonts_Precision_Subset::sign( 'syhtcn', $canon['hex'], $exp, $secret );

$s_headings = array( 'cdn_enabled' => 1, 'precision_subset' => 1, 'precision_subset_scope' => 'headings', 'region' => 'cn' );
$r_headings = WPFonts_Precision_Subset::resolve_stylesheet_url( $s_headings, 'wenfeng-syhtcn', $sample, 'zh-common', 'WenFeng', $secret, $exp );
$assert( 'subset' === $r_headings['mode'], 'WF-01 (headings): stays in subset mode with &lt; / < input' );
$assert( $canon['count'] === $r_headings['count'] && $r_headings['count'] >= 15, 'WF-01 (headings): count preserves all glyphs' );
$assert( false !== strpos( $r_headings['url'], 'sig=' . $exp_sig ), 'WF-01 (headings): HMAC signature matches full canonical character set' );
parse_str( (string) parse_url( $r_headings['url'], PHP_URL_QUERY ), $q_headings );
$assert( isset( $q_headings['text'] ) && false !== strpos( $q_headings['text'], '文' ) && false !== strpos( $q_headings['text'], 'W' ), 'WF-01 (headings): text= retains both English letters and CJK characters after <' );

$s_page = array( 'cdn_enabled' => 1, 'precision_subset' => 1, 'precision_subset_scope' => 'page', 'region' => 'cn' );
$r_page = WPFonts_Precision_Subset::resolve_stylesheet_url( $s_page, 'wenfeng-syhtcn', $sample, 'zh-common', 'WenFeng', $secret, $exp );
$assert( 'subset' === $r_page['mode'], 'WF-01 (page): stays in subset mode with &lt; / < input' );
$assert( false !== strpos( $r_page['url'], 'sig=' . $exp_sig ), 'WF-01 (page): HMAC signature matches full canonical character set' );
$exp_c = WPFonts_Precision_Subset::encode_compact_codepoints( $canon['codepoints'] );
$assert( false !== strpos( $r_page['url'], 'c=' . $exp_c ), 'WF-01 (page): compact c= encodes full codepoint set including CJK' );

// -----------------------------------------------------------------------------
// 2. WF-04 (P1): Oversized subset URL (> MAX_SUBSET_URL_BYTES) falls back to static CSS
// -----------------------------------------------------------------------------
// 1190 highly scattered codepoints across BMP + SIP produce >3072 byte compact URL while <=1200 count cap.
$scattered = '';
for ( $i = 0; $i < 1190; $i++ ) {
	$cp = 0x3400 + ( $i * 500 );
	if ( $cp >= 0xD800 && $cp <= 0xDFFF ) {
		$cp += 0x1000;
	}
	$scattered .= WPFonts_Precision_Subset::codepoint_to_utf8( $cp );
}
$r_long = WPFonts_Precision_Subset::resolve_stylesheet_url( $s_page, 'wenfeng-syhtcn', $scattered, 'zh-common', 'WenFeng', $secret, $exp );
$assert( 'static' === $r_long['mode'], 'WF-04: oversized page subset URL falls back to static CSS' );
$w_long = WPFonts_Precision_Subset::build_subset_woff2_url( $s_page, 'wenfeng-syhtcn', $scattered, $secret, $exp );
$assert( '' === $w_long, 'WF-04: oversized woff2 subset URL returns empty for static fallback' );

// 290 4-byte SIP codepoints in headings mode exceed 3072 bytes via percent-encoding -> also falls back.
$sip_headings = '';
for ( $i = 0; $i < 290; $i++ ) {
	$sip_headings .= WPFonts_Precision_Subset::codepoint_to_utf8( 0x20000 + $i );
}
$r_long_h = WPFonts_Precision_Subset::resolve_stylesheet_url( $s_headings, 'wenfeng-syhtcn', $sip_headings, 'zh-common', 'WenFeng', $secret, $exp );
$assert( 'static' === $r_long_h['mode'], 'WF-04: oversized headings subset URL falls back to static CSS' );

// -----------------------------------------------------------------------------
// 3. WF-02 (P1): ZIP pre-extraction whitelist, traversal, dotfiles, symlinks, zip bomb
// -----------------------------------------------------------------------------
$make_zip = static function ( $filename, array $entries, $symlink_name = '' ) use ( $work ) {
	$path = $work . '/' . $filename;
	$z    = new ZipArchive();
	$z->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( $entries as $name => $content ) {
		$z->addFromString( $name, $content );
		if ( $symlink_name === $name && method_exists( $z, 'setExternalAttributesName' ) ) {
			$z->setExternalAttributesName( $name, ZipArchive::OPSYS_UNIX, ( 0120777 << 16 ) );
		}
	}
	$z->close();
	return $path;
};

$base_entries = array(
	'result.css' => '@font-face{font-family:"Demo";src:url("a.woff2");}',
	'a.woff2'    => 'wOF2-bytes',
);

$good_zip = $make_zip( 'good.zip', $base_entries + array( 'meta.json' => '{}', 'LICENSE.txt' => 'OFL' ) );
$assert( true === WPFonts_Zip_Guard::validate_archive( $good_zip, WPFonts_Packages::MAX_FILES, WPFonts_Packages::MAX_BYTES ), 'WF-02: valid woff2/css/json/txt ZIP passes pre-extraction check' );

foreach ( array( 'xss.html', 'vec.svg', 'evil.js', '.user.ini', 'shell.php5', 'backdoor.php', '.htaccess', 'web.config', '../escape.woff2', '.hidden/a.css' ) as $bad_entry ) {
	$bad_zip = $make_zip( 'bad-' . md5( $bad_entry ) . '.zip', $base_entries + array( $bad_entry => 'payload' ) );
	$res     = WPFonts_Zip_Guard::validate_archive( $bad_zip, WPFonts_Packages::MAX_FILES, WPFonts_Packages::MAX_BYTES );
	$assert( is_wp_error( $res ), 'WF-02: pre-extraction rejects forbidden entry ' . $bad_entry );
	$install_res = WPFonts_Packages::install_local_zip( $bad_zip, 'bad.zip' );
	$assert( is_wp_error( $install_res ), 'WF-02: install_local_zip rejects ' . $bad_entry . ' before unzip_file()' );
}

$sym_zip = $make_zip( 'symlink.zip', $base_entries + array( 'link.txt' => '/etc/passwd' ), 'link.txt' );
$assert( is_wp_error( WPFonts_Zip_Guard::validate_archive( $sym_zip, WPFonts_Packages::MAX_FILES, WPFonts_Packages::MAX_BYTES ) ), 'WF-02: rejects Unix symlink ZIP entry before extraction' );

// Zip bomb: 2 MiB of zero bytes compresses to ~2 KiB (ratio > 100x).
$bomb_zip = $make_zip( 'bomb.zip', $base_entries + array( 'pad.txt' => str_repeat( '0', 2097152 ) ) );
$assert( is_wp_error( WPFonts_Zip_Guard::validate_archive( $bomb_zip, WPFonts_Packages::MAX_FILES, WPFonts_Packages::MAX_BYTES ) ), 'WF-02: rejects high-ratio Zip Bomb before extraction' );

$assert( ! is_dir( $work . '/uploads/wpfonts/packages' ), 'WF-02: rejected ZIPs never touch uploads/wpfonts/packages directory' );

// -----------------------------------------------------------------------------
// 4. P1-7: Legacy PUC Cron cleared on upgrade schedule check, deactivate, and uninstall
// -----------------------------------------------------------------------------
WPFonts_Catalog::ensure_schedule();
$assert( in_array( 'puc_cron_check_updates-wpfonts', $GLOBALS['__wpf_ra_cleared_hooks'], true ), 'P1-7: ensure_schedule() cleans legacy puc_cron_check_updates-wpfonts' );

$GLOBALS['__wpf_ra_cleared_hooks'] = array();
WPFonts_Catalog::deactivate();
$assert( in_array( 'puc_cron_check_updates-wpfonts', $GLOBALS['__wpf_ra_cleared_hooks'], true ), 'P1-7: deactivate() clears puc_cron_check_updates-wpfonts' );

$GLOBALS['__wpf_ra_cleared_hooks'] = array();
require dirname( __DIR__ ) . '/uninstall.php';
$assert( in_array( 'puc_cron_check_updates-wpfonts', $GLOBALS['__wpf_ra_cleared_hooks'], true ), 'P1-7: uninstall.php clears puc_cron_check_updates-wpfonts' );

// -----------------------------------------------------------------------------
// 5. Stage 2 HOSTS preservation check (`auto` & `pro` remain defined, probe defaults to 4 lines)
// -----------------------------------------------------------------------------
$assert( isset( WPFonts_Link::HOSTS['auto'] ) && 'cdn.windfonts.com' === WPFonts_Link::HOSTS['auto'], 'Stage 2 HOSTS preserves auto => cdn.windfonts.com' );
$assert( isset( WPFonts_Link::HOSTS['pro'] ) && 'pro.windfonts.com' === WPFonts_Link::HOSTS['pro'], 'Stage 2 HOSTS preserves pro => pro.windfonts.com' );
$assert( array( 'cn', 'hk', 'en', 'jp' ) === WPFonts_Link::DEFAULT_ENABLED_PROBE_REGIONS, 'DEFAULT_ENABLED_PROBE_REGIONS stays [cn, hk, en, jp]' );

// Cleanup temp dir.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $work, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
foreach ( $it as $f ) {
	if ( $f->isDir() ) {
		@rmdir( $f->getPathname() );
	} else {
		@unlink( $f->getPathname() );
	}
}
@rmdir( $work );

if ( $failed > 0 ) {
	fwrite( STDERR, "release-audit-20270102: {$passed} passed, {$failed} failed\n" );
	exit( 1 );
}
echo "PASS: release-audit-20270102 ({$passed}/{$passed} assertions)\n";
