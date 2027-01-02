<?php
/**
 * Plugin Name: 文派字库
 * Plugin URI: https://wpcy.com/fonts
 * Description: 文派字库（WPFonts）：提供中英日韩系统字体栈与按需加载的文风云中文动态子集字体库，并集成古腾堡编辑器字体面板。
 * Version: 1.3.0
 * Requires at least: 6.5
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * Author: 文派开源
 * Author URI: https://wpcy.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wpfonts
 * Domain Path: /languages
 * Update URI: https://updates.wenpai.net
 *
 * System font stacks stay on when the CDN is off. The CDN client prints an
 * allowlisted stylesheet link and does not delete Global Styles or uploaded
 * fonts on uninstall. Enabled packages and
 * confirmed cloud faces are copied into the user Global Styles post. Theme
 * files on disk are left alone. Unchecked system-font languages are not
 * registered. A Chinese fallback chosen in settings is appended to Latin
 * stacks by plugin CSS and the global stylesheet filter. That path does not
 * edit theme.json or the user Global Styles post.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFONTS_VERSION', '1.3.0' );
define( 'WPFONTS_FILE', __FILE__ );
define( 'WPFONTS_DIR_URL', plugin_dir_url( __FILE__ ) );
define( 'WPFONTS_DIR_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFONTS_BASENAME', plugin_basename( __FILE__ ) );

require_once WPFONTS_DIR_PATH . 'lib/wenpai-admin-ui/php/load.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-ecosystem.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-link.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-health.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-compliance-scanner.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-settings.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-multisite-store.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-telemetry.php';
require_once WPFONTS_DIR_PATH . 'includes/demo/class-wpfonts-demo-catalog.php';
require_once WPFONTS_DIR_PATH . 'includes/demo/class-wpfonts-demo-fixtures.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-google-fonts.php';
WPFonts_Google_Fonts::init();
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-usage.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-catalog.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-packages.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-windtype-bridge.php';
WPFonts_WindType_Bridge::init();
WPFonts_Wfpack_Health::init();
require_once WPFONTS_DIR_PATH . 'includes/subset/class-wpfonts-precision-subset.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-embed.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-library.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-cjk.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-global-styles.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-editor.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-transfer.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-schema.php';
require_once WPFONTS_DIR_PATH . 'includes/admin/class-wpfonts-multisite-ui.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-admin.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-abilities.php';
WPFonts_Abilities::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-cli.php';
	require_once WPFONTS_DIR_PATH . 'includes/demo/class-wpfonts-demo-cli.php';
	WP_CLI::add_command( 'wpfonts demo', 'WPFonts_Demo_CLI_Command' );
	WP_CLI::add_command( 'fonts demo', 'WPFonts_Demo_CLI_Command' );
}

register_activation_hook( __FILE__, array( 'WPFonts_Catalog', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPFonts_Catalog', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'WPFonts_Telemetry', 'deactivate' ) );
add_action(
	'plugins_loaded',
	static function () {
		WPFonts_Multisite_Store::init();
		( new WPFonts_Multisite_UI() )->init();
		WPFonts_Telemetry::init();
		WPFonts_Telemetry::register_suite();
	},
	12
);
add_filter( 'cron_schedules', array( 'WPFonts_Catalog', 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Interval is WPFonts_Catalog::MONTH_INTERVAL (2592000 seconds, about 30 days) in cron_schedules().
add_action( WPFonts_Catalog::CRON_HOOK, array( 'WPFonts_Catalog', 'run_cron' ) );
add_action( WPFonts_Catalog::BOOTSTRAP_HOOK, array( 'WPFonts_Catalog', 'run_bootstrap' ) );
add_action( 'init', array( 'WPFonts_Catalog', 'ensure_schedule' ) );

/**
 * Load bundled translations.
 *
 * @return void
 */
function wp_fonts_load_textdomain() {
	load_plugin_textdomain( 'wpfonts', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'wp_fonts_load_textdomain', 1 );

/**
 * Register local system-font collections.
 *
 * Collection JSON contains font-family stacks only. It does not load remote
 * stylesheets or font binaries. A registration failure is reported through
 * wpfonts_collection_registration_error and does not alter Global Styles.
 *
 * Priority 25 runs after WPFonts_Library (priority 20) so 文风字体 and 文风云
 * appear before these collections in the Font Library.
 *
 * @return void
 */
function wp_fonts_register_collections() {
	if ( ! function_exists( 'wp_register_font_collection' ) ) {
		return;
	}

	$categories = array(
		array(
			'slug' => 'sans-serif',
			'name' => __( 'Sans Serif', 'wpfonts' ),
		),
		array(
			'slug' => 'serif',
			'name' => __( 'Serif', 'wpfonts' ),
		),
		array(
			'slug' => 'monospace',
			'name' => __( 'Monospace', 'wpfonts' ),
		),
		array(
			'slug' => 'handwriting',
			'name' => __( 'Handwriting', 'wpfonts' ),
		),
	);

	$collections = array(
		'wp-fonts-stacks-cn' => array(
			'name'        => __( '系统 · 中文', 'wpfonts' ),
			'description' => __( '使用设备自带的中文字体，无需下载。', 'wpfonts' ),
			'file'        => 'chinese.json',
			'system'      => 'cn',
		),
		'wp-fonts-stacks-en' => array(
			'name'        => __( '系统 · 英文', 'wpfonts' ),
			'description' => __( '使用设备自带的西文字体，无需下载。', 'wpfonts' ),
			'file'        => 'english.json',
			'system'      => 'en',
		),
		'wp-fonts-stacks-jp' => array(
			'name'        => __( '系统 · 日文', 'wpfonts' ),
			'description' => __( '使用设备自带的日文字体，无需下载。', 'wpfonts' ),
			'file'        => 'japanese.json',
			'system'      => 'jp',
		),
		'wp-fonts-stacks-kr' => array(
			'name'        => __( '系统 · 韩文', 'wpfonts' ),
			'description' => __( '使用设备自带的韩文字体，无需下载。', 'wpfonts' ),
			'file'        => 'korean.json',
			'system'      => 'kr',
		),
	);

	foreach ( $collections as $slug => $collection ) {
		$system = isset( $collection['system'] ) ? (string) $collection['system'] : '';
		if ( '' !== $system && class_exists( 'WPFonts_Settings', false ) && ! WPFonts_Settings::system_enabled( $system ) ) {
			continue;
		}
		$result = wp_register_font_collection(
			$slug,
			array(
				'name'          => $collection['name'],
				'description'   => $collection['description'],
				'categories'    => $categories,
				'font_families' => path_join( WPFONTS_DIR_PATH, 'collection/' . $collection['file'] ),
			)
		);

		if ( is_wp_error( $result ) ) {
			/**
			 * Fires when a WPFonts collection cannot be registered.
			 *
			 * @param WP_Error $result Registration error.
			 * @param string   $slug   Collection slug.
			 */
			do_action( 'wpfonts_collection_registration_error', $result, $slug );
		}
	}
}
add_action( 'init', 'wp_fonts_register_collections', 25 );

/**
 * Load WenPai Bridge updater only for wp-admin, WP-Cron, and WP-CLI.
 *
 * Front-end page views skip the updater. Update checks and plugin info use
 * WordPress 5.8+ Update URI hooks targeting updates.wenpai.net.
 *
 * @return void
 */
function wp_fonts_initialize_update_checker() {
	$is_wp_cli = defined( 'WP_CLI' ) && WP_CLI;

	if ( ! is_admin() && ! wp_doing_cron() && ! $is_wp_cli ) {
		return;
	}

	$updater = WPFONTS_DIR_PATH . 'includes/class-wpfonts-updater.php';
	if ( ! is_readable( $updater ) ) {
		return;
	}

	require_once $updater;

	new WPFonts_Updater( WPFONTS_BASENAME, WPFONTS_VERSION );
}
add_action( 'plugins_loaded', 'wp_fonts_initialize_update_checker', 20 );
