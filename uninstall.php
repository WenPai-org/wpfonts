<?php
/**
 * Remove WPFonts options only.
 *
 * Global Styles and uploaded fonts belong to WordPress and are left in place.
 * The slug list that remembers which families this plugin wrote is removed;
 * the families themselves stay in the user styles post.
 *
 * @package WPFonts
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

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
delete_site_transient( 'wpfonts_updater_check_cache' );
delete_site_transient( 'wpfonts_updater_info_cache' );
delete_transient( 'wpfonts_updater_check_cache' );
delete_transient( 'wpfonts_updater_info_cache' );
delete_transient( 'wpfonts_cat_bootstrap' );
delete_transient( 'wpfonts_cat_backoff' );
delete_transient( 'wpfonts_cat_backoff_n' );
delete_transient( 'wpfonts_cat_refresh' );
delete_transient( 'wpfonts_cat_inflight' );
delete_transient( 'wpfonts_subset_breaker' );

/**
 * Drop the catalog snapshot and its cron event. Installed font packages stay.
 *
 * @return void
 */
function wpfonts_uninstall_catalog() {
	wp_clear_scheduled_hook( 'wpfonts_catalog_refresh' );
	wp_clear_scheduled_hook( 'wpfonts_catalog_bootstrap' );
	$uploads = wp_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		return;
	}
	$catalog = trailingslashit( $uploads['basedir'] ) . 'wpfonts/catalog.json';
	if ( is_file( $catalog ) ) {
		wp_delete_file( $catalog );
	}
	if ( is_file( $catalog . '.tmp' ) ) {
		wp_delete_file( $catalog . '.tmp' );
	}
}

wpfonts_uninstall_catalog();
