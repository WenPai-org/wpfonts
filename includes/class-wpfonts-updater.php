<?php
/**
 * WenPai Bridge (`updates.wenpai.net`) native plugin updater for WPFonts.
 *
 * Uses WordPress 5.8+ `Update URI: https://updates.wenpai.net` via the
 * `update_plugins_updates.wenpai.net` and `plugins_api` filters.
 *
 * Cooperatively yields when WP-China-Yes centralized updates are active via
 * `wpfonts_updater_override` or `wenpai_updater_override`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'WPFonts_Updater' ) ) {
	return;
}

/**
 * Handles update checks and plugin details modal data against `updates.wenpai.net`.
 */

require_once __DIR__ . '/updater/trait-wpfonts-updater-hooks.php';
require_once __DIR__ . '/updater/trait-wpfonts-updater-http-markdown.php';

class WPFonts_Updater {

	use WPFonts_Updater_Hooks_Trait;
	use WPFonts_Updater_Http_Markdown_Trait;

	/**
	 * Updater implementation version.
	 *
	 * @var string
	 */
	const VERSION = '1.2.0';

	/**
	 * Default WenPai Bridge API base URL.
	 *
	 * @var string
	 */
	const API_URL = 'https://updates.wenpai.net/api/v1';

	/**
	 * Default public plugin homepage URL.
	 *
	 * @var string
	 */
	const PLUGIN_HOME_URL = 'https://wpcy.com/wpfonts';

	/**
	 * Transient key for update-check responses.
	 *
	 * @var string
	 */
	const UPDATE_CACHE_KEY = 'wpfonts_updater_check_cache';

	/**
	 * Transient key for plugin-info responses.
	 *
	 * @var string
	 */
	const INFO_CACHE_KEY = 'wpfonts_updater_info_cache';

	/**
	 * Positive cache TTL in seconds (6 hours).
	 *
	 * @var int
	 */
	const CACHE_TTL = 21600;

	/**
	 * Negative cache TTL in seconds (10 minutes) for failed/404 requests.
	 *
	 * @var int
	 */
	const FAILURE_CACHE_TTL = 600;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	const HTTP_TIMEOUT = 10;

	/**
	 * Plugin basename (e.g. `wpfonts/wpfonts.php`).
	 *
	 * @var string
	 */
	private $plugin_file;

	/**
	 * Plugin directory slug (e.g. `wpfonts`).
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Currently installed plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Initialize updater hooks unless overridden by centralized WenPai updates.
	 *
	 * @param string $plugin_file Plugin basename (`plugin_basename( __FILE__ )`).
	 * @param string $version     Currently installed plugin version.
	 */
	public function __construct( $plugin_file, $version ) {
		$this->plugin_file = (string) $plugin_file;
		$this->slug        = dirname( $this->plugin_file );
		$this->version     = (string) $version;

		if ( ! function_exists( 'apply_filters' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		$is_overridden = (bool) apply_filters( 'wpfonts_updater_override', false, $this->slug );
		if ( ! $is_overridden ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai ecosystem hook (wp-china-yes centralized updates).
			$is_overridden = (bool) apply_filters( 'wenpai_updater_override', false, $this->slug );
		}

		if ( ! $is_overridden ) {
			$this->register_hooks();
		}
	}

	/**
	 * Register WordPress update and plugin information hooks.
	 *
	 * @return void
	 */
	private function register_hooks() {
		add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );

		if ( function_exists( 'add_action' ) ) {
			add_action( 'upgrader_process_complete', array( $this, 'purge_cache' ), 10, 2 );
		}
	}
}
