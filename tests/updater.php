<?php
/**
 * Unit tests for WPFonts_Updater (`updates.wenpai.net`).
 *
 * Covers:
 * - Plugin header Update URI and unchanged RC version (`2.0.0-rc.22`)
 * - Hook registration and cooperative `wpfonts_updater_override` / `wenpai_updater_override`
 * - `update_plugins_updates.wenpai.net` update available (`2.0.0-rc.22` -> `2.0.0` / `2.0.1`)
 * - `update_plugins_updates.wenpai.net` no update (`1.1.0`, `2.0.0-rc.22`, `2.0.0-rc.21`, empty `plugins`)
 * - Graceful degradation and negative caching on WP_Error, HTTP 404, HTTP 500, invalid JSON
 * - Positive caching and cache purge on `upgrader_process_complete`
 * - Custom API URL via `wpfonts_updater_api_url` filter
 * - `plugins_api` formatted response for `wpfonts`, local fallback on failure, pass-through for other slugs/actions
 * - Safe icon/banner/URL normalization (drops broken `svg`, rejects non-HTTP schemes)
 * - `WP_HTTP_BLOCK_EXTERNAL` and `WP_ACCESSIBLE_HOSTS` enforcement
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_PLUGIN_DIR', dirname( dirname( __DIR__ ) ) );

require __DIR__ . '/updater/stubs.php';

require dirname( __DIR__ ) . '/includes/class-wpfonts-updater.php';

$failures = array();
$checks   = 0;
$assert   = static function ( $condition, $message ) use ( &$failures, &$checks ) {
	++$checks;
	if ( ! $condition ) {
		$failures[] = $message;
	}
};

$reset_env = static function () {
	$GLOBALS['wpfonts_test_filters']    = array();
	$GLOBALS['wpfonts_test_actions']    = array();
	$GLOBALS['wpfonts_test_transients'] = array();
	$GLOBALS['wpfonts_test_http_log']   = array();
	$GLOBALS['wpfonts_test_http_queue'] = array();
};

// 1. Plugin header check: Update URI and unchanged RC version.
$main_src = (string) file_get_contents( dirname( __DIR__ ) . '/wpfonts.php' );
$assert(
	1 === preg_match( '/^ \* Update URI:\s*https:\/\/updates\.wenpai\.net$/m', $main_src ),
	'Plugin header Update URI must equal https://updates.wenpai.net.'
);
$assert(
	1 === preg_match( '/^ \* Version:\s*2\.0\.0-rc\.22$/m', $main_src ),
	'Plugin header Version must stay 2.0.0-rc.22.'
);
$assert(
	false === strpos( $main_src, 'plugin-update-checker' ) && false === strpos( $main_src, 'updates.weixiaoduo.com' ),
	'wpfonts.php must not reference legacy plugin-update-checker or updates.weixiaoduo.com.'
);

require __DIR__ . '/updater/cases.php';
