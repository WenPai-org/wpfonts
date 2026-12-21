<?php
/**
 * Standalone offline PHP unit & modularity test runner for WPFonts CI.
 *
 * Executes every offline PHP suite under `tests/*.php` while skipping
 * `wp-runtime-smoke.php` (which requires a live WordPress 6.5+ `wp eval-file` runtime).
 *
 * @package WPFonts
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open

$wpfonts_repo_root = dirname( __DIR__ );
$wpfonts_top_files = glob( $wpfonts_repo_root . '/tests/*.php' );
$wpfonts_top_files = is_array( $wpfonts_top_files ) ? $wpfonts_top_files : array();
sort( $wpfonts_top_files );

$wpfonts_skip = array(
	'run.php'              => true,
	'wp-runtime-smoke.php' => true,
);

$wpfonts_suites  = array();
$wpfonts_skipped = 0;
foreach ( $wpfonts_top_files as $wpfonts_path ) {
	$wpfonts_base = basename( $wpfonts_path );
	if ( isset( $wpfonts_skip[ $wpfonts_base ] ) ) {
		if ( 'wp-runtime-smoke.php' === $wpfonts_base ) {
			++$wpfonts_skipped;
		}
		continue;
	}
	$wpfonts_suites[] = $wpfonts_path;
}

if ( count( $wpfonts_suites ) < 20 ) {
	fwrite( STDERR, "ERROR: expected at least 20 offline PHP test suites.\n" );
	exit( 1 );
}

$wpfonts_failed = array();
foreach ( $wpfonts_suites as $wpfonts_suite_path ) {
	$wpfonts_rel  = substr( $wpfonts_suite_path, strlen( $wpfonts_repo_root ) + 1 );
	$wpfonts_desc = array(
		0 => array( 'pipe', 'r' ),
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$wpfonts_proc = proc_open(
		array( PHP_BINARY, $wpfonts_suite_path ),
		$wpfonts_desc,
		$wpfonts_pipes,
		$wpfonts_repo_root
	);
	if ( ! is_resource( $wpfonts_proc ) ) {
		fwrite( STDERR, "FAIL {$wpfonts_rel} (unable to spawn php)\n" );
		$wpfonts_failed[] = $wpfonts_rel;
		continue;
	}
	fclose( $wpfonts_pipes[0] );
	$wpfonts_stdout = (string) stream_get_contents( $wpfonts_pipes[1] );
	$wpfonts_stderr = (string) stream_get_contents( $wpfonts_pipes[2] );
	fclose( $wpfonts_pipes[1] );
	fclose( $wpfonts_pipes[2] );
	$wpfonts_rc = proc_close( $wpfonts_proc );

	$wpfonts_lines = preg_split( '/\r\n|\r|\n/', trim( $wpfonts_stdout ) );
	$wpfonts_tail  = is_array( $wpfonts_lines ) && ! empty( $wpfonts_lines )
		? (string) end( $wpfonts_lines )
		: '';

	if ( 0 !== $wpfonts_rc ) {
		echo "FAIL {$wpfonts_rel} (exit={$wpfonts_rc})\n";
		if ( '' !== trim( $wpfonts_stdout ) ) {
			echo $wpfonts_stdout . "\n";
		}
		if ( '' !== trim( $wpfonts_stderr ) ) {
			fwrite( STDERR, $wpfonts_stderr . "\n" );
		}
		$wpfonts_failed[] = $wpfonts_rel;
	} else {
		echo "PASS {$wpfonts_rel}: {$wpfonts_tail}\n";
	}
}

$wpfonts_total  = count( $wpfonts_suites );
$wpfonts_passed = $wpfonts_total - count( $wpfonts_failed );
echo "offline php suites: {$wpfonts_passed}/{$wpfonts_total} passed ({$wpfonts_skipped} wp-eval-file suites skipped offline)\n";

exit( empty( $wpfonts_failed ) ? 0 : 1 );
