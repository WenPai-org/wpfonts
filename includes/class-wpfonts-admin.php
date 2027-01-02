<?php
/**
 * Settings screens: 概览, 设置, 工具, and 帮助 in the header.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wenpai admin shell for WPFonts.
 */

require_once __DIR__ . '/admin/trait-wpfonts-admin-hooks.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-suite-diagnostics.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-shell.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-tools.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-notices-cjk.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-catalog-fields.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-v2-fields.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-preview-status.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-packages-actions.php';
require_once __DIR__ . '/admin/trait-wpfonts-admin-wfpack.php';

class WPFonts_Admin {

	use WPFonts_Admin_Hooks_Trait;
	use WPFonts_Admin_Suite_Diagnostics_Trait;
	use WPFonts_Admin_Shell_Trait;
	use WPFonts_Admin_Tools_Trait;
	use WPFonts_Admin_Notices_CJK_Trait;
	use WPFonts_Admin_Catalog_Fields_Trait;
	use WPFonts_Admin_V2_Fields_Trait;
	use WPFonts_Admin_Preview_Status_Trait;
	use WPFonts_Admin_Packages_Actions_Trait;
	use WPFonts_Admin_Wfpack_Trait;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_wpfonts_recheck', array( __CLASS__, 'recheck' ) );
		add_action( 'admin_post_wpfonts_reset_breaker', array( __CLASS__, 'reset_breaker' ) );
		add_action( 'wp_ajax_wpfonts_catalog', array( __CLASS__, 'ajax_catalog' ) );
		add_action( 'wp_ajax_wpfonts_compliance_scan', array( 'WPFonts_Compliance_Scanner', 'ajax_scan' ) );
		add_action( 'admin_post_wpfonts_install_package', array( __CLASS__, 'install_package' ) );
		add_action( 'admin_post_wpfonts_install_package_url', array( __CLASS__, 'install_package_url' ) );
		add_action( 'admin_post_wpfonts_package_verify', array( __CLASS__, 'verify_package' ) );
		add_action( 'admin_post_wpfonts_package_toggle', array( __CLASS__, 'toggle_package' ) );
		add_action( 'admin_post_wpfonts_package_delete', array( __CLASS__, 'delete_package' ) );
		add_action( 'admin_post_wpfonts_export', array( __CLASS__, 'export_migration' ) );
		add_action( 'admin_post_wpfonts_import', array( __CLASS__, 'import_migration' ) );
		add_action( 'admin_notices', array( __CLASS__, 'cdn_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'locale_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_plugin_links' ), 5 );
		add_filter( 'gettext', array( __CLASS__, 'saved_label' ), 10, 3 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite contract.
		add_filter( 'wpcy_service_status', array( __CLASS__, 'filter_wpcy_service_status' ), 15, 2 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics contract (D-54).
		add_filter( 'wenpai_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 15 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics contract alias (D-54).
		add_filter( 'wenpai_admin_ui_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 15 );
	}

	/**
	 * Advisory notice on the WPFonts admin screen when a Traditional/Japanese
	 * site selected only the Simplified-only `wenfeng-syhtcn` subset.
	 *
	 * @return void
	 */
	public static function locale_notice() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen check.
		if ( ! isset( $_GET['page'] ) || 'wpfonts' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( ! class_exists( 'WPFonts_CJK', false ) || ! method_exists( 'WPFonts_CJK', 'locale_health_hint' ) ) {
			return;
		}
		$hint = WPFonts_CJK::locale_health_hint( WPFonts_Settings::get() );
		if ( 'mismatch' !== $hint['status'] || '' === $hint['message'] ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			esc_html( $hint['message'] )
		);
	}
}

WPFonts_Admin::init();
