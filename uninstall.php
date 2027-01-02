<?php
/**
 * Remove WPFonts options, transients, and catalog snapshot on single-site and Multisite.
 *
 * User theme styles and uploaded font files belong to WordPress and are left in place.
 * The slug list that remembers which families this plugin wrote is removed;
 * the families themselves stay in the user styles post.
 *
 * @package WPFonts
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'wpfonts_uninstall_catalog' ) ) {
	/**
	 * Drop the catalog snapshot and its cron events. Installed font packages stay.
	 *
	 * @return void
	 */
	function wpfonts_uninstall_catalog() {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'wpfonts_catalog_refresh' );
			wp_clear_scheduled_hook( 'wpfonts_catalog_bootstrap' );
			wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpfonts' );
			wp_clear_scheduled_hook( 'puc_cron_check_updates-wpfonts' );
		}
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return;
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return;
		}
		$base    = function_exists( 'trailingslashit' ) ? trailingslashit( $uploads['basedir'] ) : rtrim( (string) $uploads['basedir'], '/\\' ) . '/';
		$catalog = $base . 'wpfonts/catalog.json';
		if ( is_file( $catalog ) && function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $catalog );
		}
		if ( is_file( $catalog . '.tmp' ) && function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $catalog . '.tmp' );
		}
	}
}

$wpfonts_uninstall_site = static function () {
	if ( function_exists( 'delete_option' ) ) {
		delete_option( 'wpfonts_settings' );
		delete_option( 'wpfonts_api_key' );
		delete_option( 'wpfonts_subset_secret' );
		delete_option( 'wpfonts_packages' );
		delete_option( 'wpfonts_gs_slugs' );
		delete_option( 'wpfonts_usage' );
		delete_option( 'wpfonts_catalog_snapshot' );
		delete_option( 'wpfonts_catalog_etag' );
		delete_option( 'wpfonts_catalog_backoff' );
		delete_option( 'wpfonts_cat_boot_queued' );
		delete_option( 'wpfonts_cat_inflight' );
		delete_option( 'wpfonts_ms_store' );
		delete_option( 'wpfonts_telemetry_opt_in' );
		delete_option( 'wenpai_eco_services_wpfonts' );
		delete_option( '_wpfonts_demo_backup' );
		delete_option( '_wpfonts_demo_state' );
		delete_option( '_wpfonts_demo_seeded_at' );
	}
	if ( function_exists( 'delete_transient' ) ) {
		delete_transient( 'wpfonts_updater_check_cache' );
		delete_transient( 'wpfonts_updater_info_cache' );
		delete_transient( 'wpfonts_cat_bootstrap' );
		delete_transient( 'wpfonts_cat_backoff' );
		delete_transient( 'wpfonts_cat_backoff_n' );
		delete_transient( 'wpfonts_cat_refresh' );
		delete_transient( 'wpfonts_cat_inflight' );
		delete_transient( 'wpfonts_subset_breaker' );
	}
	wpfonts_uninstall_catalog();
};

if ( function_exists( 'delete_site_transient' ) ) {
	delete_site_transient( 'wpfonts_updater_check_cache' );
	delete_site_transient( 'wpfonts_updater_info_cache' );
}

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	if ( function_exists( 'delete_site_option' ) ) {
		delete_site_option( 'wpfonts_settings' );
		delete_site_option( 'wpfonts_settings_network_locked' );
		delete_site_option( 'wpfonts_api_key' );
		delete_site_option( 'wpfonts_subset_secret' );
		delete_site_option( 'wpfonts_ms_store' );
		delete_site_option( 'wpfonts_network_enabled' );
		delete_site_option( 'wenpai_eco_services_wpfonts' );
		delete_site_option( 'wenpai_core_hide_subsite_menu_wpfonts' );
	}
	if (
		function_exists( 'get_sites' )
		&& function_exists( 'switch_to_blog' )
		&& function_exists( 'restore_current_blog' )
	) {
		$wpfonts_site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		if ( is_array( $wpfonts_site_ids ) ) {
			foreach ( $wpfonts_site_ids as $wpfonts_site_id ) {
				switch_to_blog( (int) $wpfonts_site_id );
				try {
					$wpfonts_uninstall_site();
				} finally {
					restore_current_blog();
				}
			}
		}
	} else {
		$wpfonts_uninstall_site();
	}
} else {
	$wpfonts_uninstall_site();
}
