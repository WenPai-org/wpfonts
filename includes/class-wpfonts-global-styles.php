<?php
/**
 * Copy enabled package families and confirmed cloud faces into user Global Styles.
 *
 * WordPress keeps those choices in the wp_global_styles post for the active
 * theme. This class updates that post only. It does not write files in the
 * theme directory, and it does not remove font families the site owner added.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps WPFonts font-family presets in the user theme JSON.
 */

require_once __DIR__ . '/global-styles/trait-wpfonts-global-styles-sync.php';
require_once __DIR__ . '/global-styles/trait-wpfonts-global-styles-storage.php';

class WPFonts_Global_Styles {

	use WPFonts_Global_Styles_Sync_Trait;
	use WPFonts_Global_Styles_Storage_Trait;

	/**
	 * Slugs written by the last successful sync. A wenfeng-* entry is removed
	 * only when it is in this list. Older wpfonts-pkg-* package ids can still
	 * be removed from the prefix alone.
	 *
	 * @var string
	 */
	const OWNED_OPTION = 'wpfonts_gs_slugs';

	/**
	 * True while a sync is already running.
	 *
	 * @var bool
	 */
	private static $busy = false;

	/**
	 * Hook package, settings, and a guarded init reconcile.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'reconcile' ), 30 );
		add_action( 'add_option_wpfonts_packages', array( __CLASS__, 'on_store_change' ), 10, 3 );
		add_action( 'update_option_wpfonts_packages', array( __CLASS__, 'on_store_change' ), 10, 3 );
		add_action( 'delete_option_wpfonts_packages', array( __CLASS__, 'on_store_change' ), 10, 3 );
		add_action( 'add_option_wpfonts_settings', array( __CLASS__, 'on_store_change' ), 10, 3 );
		add_action( 'update_option_wpfonts_settings', array( __CLASS__, 'on_settings' ), 10, 3 );
		add_action( 'delete_option_wpfonts_settings', array( __CLASS__, 'on_store_change' ), 10, 3 );
	}
}

WPFonts_Global_Styles::init();
