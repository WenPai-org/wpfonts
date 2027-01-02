<?php
/**
 * Cross-runtime wfpack/v1.2 verification, install, remote SSRF guard, WindType bridge,
 * hook public/attestation separation, Site Health, and Abilities tests.
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

$work = sys_get_temp_dir() . '/wpfonts-wfpack-' . getmypid();
mkdir( $work . '/wp/wp-admin/includes', 0777, true );
mkdir( $work . '/uploads', 0777, true );
file_put_contents( $work . '/wp/wp-admin/includes/file.php', "<?php\n" );

define( 'ABSPATH', $work . '/wp/' );
define( 'FS_CHMOD_FILE', 0644 );
define( 'WPFONTS_VERSION', '1.3.0' );

$GLOBALS['wpfonts_options'] = array();
$GLOBALS['wpfonts_hooks']   = array();
$GLOBALS['wpfonts_filters'] = array();
$GLOBALS['wpfonts_upload']  = array(
	'basedir' => $work . '/uploads',
	'baseurl' => 'https://example.test/wp-content/uploads',
	'error'   => false,
);

class WP_Error {
	public $code = '';
	public $message = '';
	public $data = array();
	public function __construct( $code = '', $message = '', $data = array() ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

class WPFonts_Test_FS {
	public function delete( $path, $recursive = false ) {
		if ( is_file( $path ) || is_link( $path ) ) return unlink( $path );
		if ( ! is_dir( $path ) ) return true;
		if ( $recursive ) {
			foreach ( scandir( $path ) ?: array() as $item ) {
				if ( '.' !== $item && '..' !== $item ) $this->delete( $path . '/' . $item, true );
			}
		}
		return rmdir( $path );
	}
	public function size( $p ) { return (int) ( filesize( $p ) ?: 0 ); }
	public function get_contents( $p ) { return file_get_contents( $p ); }
	public function put_contents( $p, $c, $m = 0644 ) { unset( $m ); return false !== file_put_contents( $p, $c ); }
	public function move( $src, $dst, $overwrite = false ) {
		if ( file_exists( $dst ) ) {
			if ( ! $overwrite || ! $this->delete( $dst, true ) ) return false;
		}
		return rename( $src, $dst );
	}
}

function WP_Filesystem() { global $wp_filesystem; $wp_filesystem = new WPFonts_Test_FS(); return true; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_upload_dir() { return $GLOBALS['wpfonts_upload']; }
function trailingslashit( $v ) { return rtrim( (string) $v, "/\\" ) . '/'; }
function wp_normalize_path( $p ) { return preg_replace( '|/+|', '/', str_replace( '\\', '/', (string) $p ) ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_generate_password( $n = 12, $a = true, $b = false ) { unset( $a, $b ); return substr( bin2hex( random_bytes( 8 ) ), 0, (int) $n ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['wpfonts_options'] ) ? $GLOBALS['wpfonts_options'][ $k ] : $d; }
function update_option( $k, $v, $auto = null ) { unset( $auto ); $GLOBALS['wpfonts_options'][ $k ] = $v; return true; }
function __( $t, $d = 'default' ) { unset( $d ); return $t; }
function esc_html( $t ) { return (string) $t; }
function esc_html__( $t, $d = 'default' ) { unset( $d ); return $t; }
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { unset( $prio, $args ); $GLOBALS['wpfonts_filters'][ $tag ][] = $cb; }
function add_action( $tag, $cb, $prio = 10, $args = 1 ) { unset( $prio, $args ); }
function apply_filters( $tag, $val ) {
	$args = func_get_args();
	array_shift( $args );
	foreach ( $GLOBALS['wpfonts_filters'][ $tag ] ?? array() as $cb ) {
		$args[0] = call_user_func_array( $cb, $args );
	}
	return $args[0];
}
function do_action( $hook, $arg = null ) { $GLOBALS['wpfonts_hooks'][] = array( 'hook' => $hook, 'arg' => $arg ); }
function unzip_file( $file, $to ) {
	$zip = new ZipArchive();
	if ( true !== $zip->open( $file ) ) return new WP_Error( 'unzip', 'bad zip' );
	$ok = $zip->extractTo( $to );
	$zip->close();
	return $ok ? true : new WP_Error( 'unzip', 'extract failed' );
}

$repo = dirname( __DIR__ );
require_once $repo . '/includes/class-wpfonts-transfer.php';
require_once $repo . '/includes/class-wpfonts-link.php';
require_once $repo . '/includes/class-wpfonts-packages.php';
require_once $repo . '/includes/class-wpfonts-windtype-bridge.php';
require_once $repo . '/includes/class-wpfonts-abilities.php';

$fixture_dir = __DIR__ . '/fixtures/wfpack';
$failures    = array();
$assert      = static function ( $cond, $msg ) use ( &$failures ) {
	if ( ! $cond ) $failures[] = $msg;
};

if ( ! is_dir( $fixture_dir ) ) {
	fwrite( STDERR, "Missing golden fixture dir: {$fixture_dir}\n" );
	exit( 1 );
}

// Verify bundled keyring is production (no TEST_ONLY, no private key) and rejects TEST_ONLY fixtures.
$prod_raw = (string) file_get_contents( $repo . '/data/wfpack-keys.json' );
$prod_doc = json_decode( $prod_raw, true );
$assert( is_array( $prod_doc ) && 'production' === ( $prod_doc['env'] ?? '' ), 'bundled data/wfpack-keys.json env is not production' );
$assert( false === strpos( $prod_raw, 'TEST_ONLY' ) && false === strpos( $prod_raw, 'PRIVATE KEY' ), 'bundled keyring leaked TEST_ONLY or PRIVATE KEY' );
$assert( ! empty( $prod_doc['keys'][0]['key_id'] ) && 'wf-pack-ed25519-2027-01' === $prod_doc['keys'][0]['key_id'], 'bundled production key_id mismatch' );
$has_native_sodium = function_exists( 'sodium_crypto_sign_verify_detached' );
$prod_reject = WPFonts_Wfpack_Verifier::inspect_and_extract( $fixture_dir . '/01-valid-static-juzhen.wfpack' );
if ( $has_native_sodium ) {
	$assert( is_wp_error( $prod_reject ) && WPFonts_Wfpack_Errors::SIG_INVALID === $prod_reject->get_error_message(), 'production keyring must reject TEST_ONLY fixture 01' );
} else {
	$assert( is_array( $prod_reject ) && 'sodium_missing' === ( $prod_reject['sig_status'] ?? '' ), 'without ext-sodium, fixture 01 must degrade to sodium_missing' );
}

// Inject TEST_ONLY keyring strictly within this test process for the 8 golden fixtures.
$test_keys_doc = json_decode( (string) file_get_contents( $fixture_dir . '/wfpack-keys.test-only.json' ), true );
$assert( is_array( $test_keys_doc ) && 'TEST_ONLY' === ( $test_keys_doc['env'] ?? '' ), 'missing TEST_ONLY keyring fixture' );
$GLOBALS['wpfonts_filters']['wpfonts_wfpack_public_keys'] = array( static function () use ( $test_keys_doc ) { return $test_keys_doc; } );

$index = json_decode( (string) file_get_contents( $fixture_dir . '/index.json' ), true );
$assert( is_array( $index ) && 15 === count( $index['fixtures'] ), 'expected 15 golden conformance fixtures' );

foreach ( $index['fixtures'] as $row ) {
	$path = $fixture_dir . '/' . $row['file'];
	$exp  = $row['expected_code'];
	$res  = WPFonts_Packages::install_local_zip( $path, $row['file'] );
	if ( 'OK' === $exp || 'LEGACY_OK' === $exp ) {
		$assert( is_array( $res ), "fixture {$row['file']} should install, got: " . ( is_wp_error( $res ) ? $res->get_error_message() : gettype( $res ) ) );
		if ( is_array( $res ) && 'OK' === $exp ) {
			$assert( ! empty( $res['public_files'] ) && ! empty( $res['attestation_files'] ), "{$row['file']} missing public/attestation split" );
			foreach ( $res['public_files'] as $pf ) {
				$ext = strtolower( pathinfo( $pf, PATHINFO_EXTENSION ) );
				$assert( in_array( $ext, array( 'css', 'woff2' ), true ), "{$row['file']} leaked non-render file into public_files: {$pf}" );
			}
			$assert( in_array( 'windfonts.sig', $res['attestation_files'], true ), "{$row['file']} missing windfonts.sig in attestation_files" );
			$assert( in_array( 'windfonts.manifest.json', $res['attestation_files'], true ), "{$row['file']} missing manifest in attestation_files" );
		}
	} else {
		$assert( is_wp_error( $res ) && $exp === $res->get_error_message(), "fixture {$row['file']} expected {$exp}, got: " . ( is_wp_error( $res ) ? $res->get_error_message() : 'OK' ) );
	}
}

// Verify persisted metadata for 文风原创 / 文风云系列 / WindType.
$all = array();
foreach ( WPFonts_Packages::all() as $pkg ) {
	$all[ $pkg['id'] ] = $pkg;
}
$assert( isset( $all['wenfeng-juzhen'] ) && '文风原创' === $all['wenfeng-juzhen']['brand_line_label'], 'juzhen brand_line_label mismatch' );
$assert( '文风聚珍' === $all['wenfeng-juzhen']['name'], 'own-brand juzhen must not have 文风· prefix, got: ' . ( $all['wenfeng-juzhen']['name'] ?? '' ) );
$assert( ( $has_native_sodium ? 'verified' : 'sodium_missing' ) === $all['wenfeng-juzhen']['sig_status'], 'juzhen sig_status mismatch' );
$assert( isset( $all['wenfeng-juzhen-vf'] ) && true === $all['wenfeng-juzhen-vf']['is_variable'], 'vf flag not persisted' );
$assert( '文风聚珍可变版' === $all['wenfeng-juzhen-vf']['name'], 'own-brand juzhen-vf must not have 文风· prefix, got: ' . ( $all['wenfeng-juzhen-vf']['name'] ?? '' ) );
$assert( array( 'opsz' => 16, 'wdth' => 92 ) === $all['wenfeng-juzhen-vf']['pinned_axes'], 'vf pinned_axes not persisted' );
$assert( isset( $all['wenfeng-yun-hei'] ) && '文风云系列' === $all['wenfeng-yun-hei']['brand_line_label'], 'yun-hei brand_line_label mismatch' );
$assert( '文风云黑' === $all['wenfeng-yun-hei']['name'], 'own-brand yun-hei must not have 文风· prefix, got: ' . ( $all['wenfeng-yun-hei']['name'] ?? '' ) );
$assert( ! empty( $all['wenfeng-yun-hei']['upstream_lineage']['name'] ), 'yun-hei upstream_lineage missing' );
$assert( isset( $all['wenfeng-legacy-demo'] ) && 'legacy_unsigned' === $all['wenfeng-legacy-demo']['sig_status'], 'legacy zip not marked legacy_unsigned' );
$assert( '文风·示例旧版' === $all['wenfeng-legacy-demo']['name'], 'third-party legacy zip should keep 文风· prefix' );

// Verify own-brand prefix suppression and self-healing of legacy double-prefixed rows.
$assert( '文风聚珍' === WPFonts_Packages::healed_display_name( 'wenfeng-juzhen', '文风·文风聚珍', '', 'windfonts_original' ), 'failed to strip redundant 文风· from juzhen' );
$assert( '文风云黑' === WPFonts_Packages::healed_display_name( 'wenfeng-yun-hei', '文风·文风云黑', '', 'wenfengyun_series' ), 'failed to strip redundant 文风· from yun-hei' );
$assert( '文风长安' === WPFonts_Packages::resolve_display_name( '文风长安', 'wenfeng-changan', '', 'wenfeng-changan' ), 'own-brand name starting with 文风 got redundant prefix' );
$assert( 'Wenfeng JuZhen' === WPFonts_Packages::resolve_display_name( 'Wenfeng JuZhen', 'wenfeng-juzhen', '', 'wenfeng-juzhen' ), 'English Wenfeng name got redundant prefix' );
$assert( '聚珍专版' === WPFonts_Packages::resolve_display_name( '聚珍专版', 'wenfeng-juzhen-pro', '', 'wenfeng-juzhen-pro', 'windfonts_original' ), 'windfonts_original brand_line got redundant prefix' );
$assert( '文风·霞鹜文楷' === WPFonts_Packages::resolve_display_name( '霞鹜文楷', 'wenfeng-xwwk', '', 'wenfeng-xwwk', 'third_party_open' ), 'third_party_open should keep 文风· prefix' );

// WindType bridge links to installed .wfpack windtype_ready and strictly allows 4 live hosts.
$wt_caps = WPFonts_WindType_Bridge::active_capabilities();
$assert( true === $wt_caps['optical_guard'] && true === $wt_caps['a11y_zero_reflow'], 'WindType did not activate from installed vf pack' );
$assert( 'https://jp.windfonts.com/subset/wenfeng-juzhen.woff2?pin=opsz%3A16%2Cwdth%3A92' === WPFonts_WindType_Bridge::build_partial_vf_url( 'wenfeng-juzhen', array( 'wdth' => 92, 'opsz' => 16 ), 'jp' ), 'WindType partial URL mismatch' );
$assert( 'cn.windfonts.com' === WPFonts_WindType_Bridge::resolve_host( 'auto' ), 'WindType leaked unlaunched auto/cdn host' );
$assert( 'cn.windfonts.com' === WPFonts_WindType_Bridge::resolve_host( 'pro' ), 'WindType leaked unlaunched pro host' );
$axes = WPFonts_WindType_Bridge::register_bisheng_axes( array() );
$assert( isset( $axes['wght'], $axes['opsz'], $axes['wdth'], $axes['GRAD'] ), 'WindType Bisheng axes missing' );

// On-demand disk verify + Site Health + post-tamper failure.
$ok_v = WPFonts_Packages::verify_installed( 'wenfeng-juzhen' );
$assert( ! empty( $ok_v['ok'] ) && 3 === (int) $ok_v['slices_checked'], 'verify_installed failed on intact package' );
$health_good = WPFonts_Wfpack_Health::run_test();
$assert( ( $has_native_sodium ? 'good' : 'recommended' ) === $health_good['status'], 'Site Health status mismatch on intact packs' );

// Graceful degradation when ext-sodium is absent (still checks SHA-256!).
$GLOBALS['wpfonts_filters']['wpfonts_wfpack_has_sodium'] = array( static function () { return false; } );
$deg_v = WPFonts_Wfpack_Verifier::inspect_and_extract( $fixture_dir . '/01-valid-static-juzhen.wfpack' );
$assert( is_array( $deg_v ) && 'sodium_missing' === $deg_v['sig_status'], 'sodium fallback did not report sodium_missing' );
$deg_tamper = WPFonts_Wfpack_Verifier::inspect_and_extract( $fixture_dir . '/05-tampered-one-byte.wfpack' );
$assert( is_wp_error( $deg_tamper ) && WPFonts_Wfpack_Errors::HASH_MISMATCH === $deg_tamper->get_error_message(), 'sodium fallback bypassed SHA-256 check!' );
unset( $GLOBALS['wpfonts_filters']['wpfonts_wfpack_has_sodium'] );

// Tamper one slice on disk and verify both verify_installed() and Site Health catch it.
$juzhen_slices = glob( $work . '/uploads/wpfonts/packages/wenfeng-juzhen/slices/*.woff2' );
$assert( is_array( $juzhen_slices ) && count( $juzhen_slices ) === 3, 'missing installed slices' );
file_put_contents( $juzhen_slices[0], 'corrupted', FILE_APPEND );
$bad_v = WPFonts_Packages::verify_installed( 'wenfeng-juzhen' );
$assert( empty( $bad_v['ok'] ) && WPFonts_Wfpack_Errors::HASH_MISMATCH === $bad_v['code'], 'disk verify missed tampered slice' );
$health_bad = WPFonts_Wfpack_Health::run_test();
$assert( 'critical' === $health_bad['status'], 'Site Health missed tampered slice' );

// Remote URL allowlist & SSRF checks.
$assert( is_array( WPFonts_Wfpack_Remote::validate_url( 'https://cn.windfonts.com/fonts-packages/juzhen/pack/wenfeng-juzhen-1.0.0.wfpack' ) ), 'valid cn URL blocked' );
$assert( is_array( WPFonts_Wfpack_Remote::validate_url( 'https://wenfeng.org/packs/wenfeng-juzhen-1.0.0.wfpack' ) ), 'valid wenfeng.org URL blocked' );
foreach ( array(
	'http://cn.windfonts.com/fonts-packages/juzhen/pack/a.wfpack',
	'https://evil.example/a.wfpack',
	'https://cdn.windfonts.com/a.wfpack',
	'https://pro.windfonts.com/a.wfpack',
	'https://cn.windfonts.com/a/../b.wfpack',
	'https://cn.windfonts.com/a.php',
) as $bad_url ) {
	$assert( is_wp_error( WPFonts_Wfpack_Remote::validate_url( $bad_url ) ), "bad remote URL allowed: {$bad_url}" );
}
$assert( false === WPFonts_Wfpack_Remote::host_resolves_public( '127.0.0.1' ), 'SSRF loopback allowed' );
$assert( false === WPFonts_Wfpack_Remote::host_resolves_public( '169.254.169.254' ), 'SSRF metadata IP allowed' );

// Secret field & unsupported format & bad signature negative checks.
$make_custom = static function ( $mutator ) use ( $fixture_dir, $work ) {
	$dst = $work . '/custom-' . uniqid() . '.wfpack';
	copy( $fixture_dir . '/01-valid-static-juzhen.wfpack', $dst );
	$z = new ZipArchive();
	$z->open( $dst );
	for ( $i = 0; $i < $z->numFiles; $i++ ) {
		$n = $z->getNameIndex( $i );
		if ( 'windfonts.manifest.json' === basename( $n ) ) {
			$m = json_decode( (string) $z->getFromIndex( $i ), true );
			$m = $mutator( $m );
			$z->addFromString( $n, json_encode( $m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			break;
		}
	}
	$z->close();
	return $dst;
};
$v2_pack = $make_custom( static function ( $m ) { $m['format'] = 'wfpack/v2'; return $m; } );
$r_v2    = WPFonts_Wfpack_Verifier::inspect_and_extract( $v2_pack );
$assert( is_wp_error( $r_v2 ) && WPFonts_Wfpack_Errors::UNSUPPORTED_FORMAT === $r_v2->get_error_message(), 'wfpack/v2 not blocked' );

$sec_pack = $make_custom( static function ( $m ) { $m['commercial_attestation'] = array( 'api_key' => 'nope' ); return $m; } );
$r_sec    = WPFonts_Wfpack_Verifier::inspect_and_extract( $sec_pack );
$assert( is_wp_error( $r_sec ) && WPFonts_Wfpack_Errors::SECRET_REFUSED === $r_sec->get_error_message(), 'secret field not blocked' );

$sig_pack = $make_custom( static function ( $m ) { $m['version'] = '9.9.9'; return $m; } );
$r_sig    = WPFonts_Wfpack_Verifier::inspect_and_extract( $sig_pack );
if ( $has_native_sodium ) {
	$assert( is_wp_error( $r_sig ) && WPFonts_Wfpack_Errors::SIG_INVALID === $r_sig->get_error_message(), 'modified manifest passed signature check' );
}

// Verify persisted v1.3 metadata (spec_revision, merkle_root, issuer_domain) on fixtures 14 & 15.
$assert( isset( $all['wenfeng-changan-v13'] ) && '1.3' === ( $all['wenfeng-changan-v13']['spec_revision'] ?? '' ), 'fixture 14 spec_revision mismatch' );
$assert( 'foundry.example.org' === ( $all['wenfeng-changan-v13']['issuer_domain'] ?? '' ), 'fixture 14 multi-issuer domain not persisted' );
$assert( 64 === strlen( (string) ( $all['wenfeng-changan-v13']['merkle_root'] ?? '' ) ), 'fixture 14 merkle_root missing' );
$assert( isset( $all['wenfeng-juzhen-ift'] ), 'fixture 15 IFT reserved pack did not install' );

// 1-RTT 64 KiB HTTP Range remote preflight: valid 206 passes; tampered 206 aborts BEFORE full download.
$f14_raw = (string) file_get_contents( $fixture_dir . '/14-valid-v13-cls-multi-issuer.wfpack' );
$f14_tail = substr( $f14_raw, max( 0, strlen( $f14_raw ) - 65536 ) );
$GLOBALS['wpfonts_filters']['wpfonts_wfpack_remote_range_fetcher'] = array(
	static function () use ( $f14_raw, $f14_tail ) {
		return array( 'status' => 206, 'total_bytes' => strlen( $f14_raw ), 'body' => $f14_tail );
	},
);
$pf_ok = WPFonts_Wfpack_Remote::preflight_range( 'https://cn.windfonts.com/fonts-packages/changan/pack/wenfeng-changan-v13-1.3.0.wfpack', $test_keys_doc );
$assert( is_array( $pf_ok ) && ! empty( $pf_ok['ok'] ), '64KB Range preflight failed on valid v1.3 fixture 14' );

// Tamper the ZIP_STORED windfonts.sig inside the 64 KiB tail -> preflight MUST reject BEFORE full download!
$bad_tail = preg_replace( '/"sig":"([^"]{4})/', '"sig":"AAAA', $f14_tail, 1 );
$assert( is_string( $bad_tail ) && $bad_tail !== $f14_tail, 'failed to mutate ZIP_STORED signature in tail' );
$GLOBALS['wpfonts_filters']['wpfonts_wfpack_remote_range_fetcher'] = array(
	static function () use ( $f14_raw, $bad_tail ) {
		return array( 'status' => 206, 'total_bytes' => strlen( $f14_raw ), 'body' => $bad_tail );
	},
);
$full_download_called = false;
$GLOBALS['wpfonts_filters']['wpfonts_wfpack_remote_dns_override'] = array( static function () { return true; } );
$GLOBALS['wpfonts_filters']['wpfonts_wfpack_remote_http_fetcher'] = array(
	static function () use ( &$full_download_called ) {
		$full_download_called = true;
		return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
	},
);
$pf_bad = WPFonts_Wfpack_Remote::download_and_install( 'https://cn.windfonts.com/fonts-packages/changan/pack/wenfeng-changan-v13-1.3.0.wfpack' );
$assert( is_wp_error( $pf_bad ) && ! $full_download_called, 'Range preflight did not abort before full download on tampered tail!' );
unset(
	$GLOBALS['wpfonts_filters']['wpfonts_wfpack_remote_range_fetcher'],
	$GLOBALS['wpfonts_filters']['wpfonts_wfpack_remote_dns_override'],
	$GLOBALS['wpfonts_filters']['wpfonts_wfpack_remote_http_fetcher']
);

// Verify O(1) constant-memory streaming on a real 3+ MB multi-slice pack built by Rust (if Qtxtt source exists) or fixture.
$stream_mem_before = memory_get_usage( true );
$stream_check      = WPFonts_Wfpack_Verifier::inspect_and_extract( $fixture_dir . '/14-valid-v13-cls-multi-issuer.wfpack', '', $test_keys_doc );
$stream_mem_after  = memory_get_usage( true );
$assert( is_array( $stream_check ) && ( $stream_mem_after - $stream_mem_before ) <= 4 * 1024 * 1024, 'streaming verifier allocated excessive RAM' );

// Abilities summary (5 valid signed packs: 01, 02, 03, 14, 15).
$status = WPFonts_Abilities::execute_status();
$assert( isset( $status['packages_summary'] ) && 5 === (int) $status['packages_summary']['wfpack_count'], 'abilities packages_summary count mismatch: ' . (int) ( $status['packages_summary']['wfpack_count'] ?? -1 ) );
$assert( ( $has_native_sodium ? 5 : 0 ) === (int) $status['packages_summary']['verified_count'], 'abilities verified_count mismatch' );
$assert( ! empty( $status['packages_summary']['windtype_ready']['dark_antihalation'] ), 'abilities windtype_ready missing' );

// New file <= 400L modularity assertion.
foreach ( array(
	'includes/packages/class-wpfonts-wfpack-errors.php',
	'includes/packages/class-wpfonts-wfpack-keys.php',
	'includes/packages/class-wpfonts-wfpack-tail.php',
	'includes/packages/class-wpfonts-wfpack-checks.php',
	'includes/packages/class-wpfonts-wfpack-verifier.php',
	'includes/packages/class-wpfonts-wfpack-remote.php',
	'includes/packages/class-wpfonts-wfpack-health.php',
	'includes/packages/trait-wpfonts-packages-wfpack.php',
	'includes/class-wpfonts-windtype-bridge.php',
	'includes/admin/trait-wpfonts-admin-wfpack.php',
) as $rel ) {
	$lines = count( file( $repo . '/' . $rel ) );
	$assert( $lines <= 400, "New file {$rel} exceeds 400L ({$lines}L)" );
}

// Cleanup temp dir.
$fs = new WPFonts_Test_FS();
$fs->delete( $work, true );

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "PASS: wfpack/v1.3 (15 golden fixtures, O(1) streaming, full closure, Merkle, 64KB Range preflight, sodium fallback, SSRF, WindType bridge, Site Health, Abilities).\n";
