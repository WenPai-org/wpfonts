<?php
/**
 * Multisite M1 option store adapter for WPFonts (MULTISITE-STD-2026-20).
 *
 * Wraps WenPai\PluginCore\Storage\MultisiteOptionStore in M1
 * (`network_default_site_override`) while keeping 100% backward compatibility
 * with existing `wpfonts_settings`, `wpfonts_api_key`, and `wpfonts_subset_secret`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Multisite_Store', false ) ) {

	/**
	 * M1 Multisite storage, lock enforcement, and subsite cleanup bridge.
	 */
	final class WPFonts_Multisite_Store {

		const STORE_KEY             = 'wpfonts_ms_store';
		const NETWORK_ENABLE_OPTION = 'wpfonts_network_enabled';

		/** @var \WenPai\PluginCore\Storage\MultisiteOptionStore|null */
		private static $store = null;

		/** @var bool */
		private static $hooks_registered = false;

		/** @var bool */
		private static $cleanup_registered = false;

		/**
		 * Ensure Plugin Core classes are loaded.
		 *
		 * @return bool
		 */
		private static function ensure_core_loaded() {
			if ( class_exists( 'WenPai\\PluginCore\\Storage\\MultisiteOptionStore' ) ) {
				return true;
			}
			if ( class_exists( 'WPFonts_Ecosystem', false ) ) {
				WPFonts_Ecosystem::ensure_core_loaded();
			}
			if ( ! class_exists( 'WenPai\\PluginCore\\Storage\\MultisiteOptionStore' ) ) {
				$loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
				if ( is_readable( $loader ) ) {
					require_once $loader;
				}
				if ( function_exists( 'wenpai_plugin_core_boot' ) ) {
					wenpai_plugin_core_boot();
				}
			}
			return class_exists( 'WenPai\\PluginCore\\Storage\\MultisiteOptionStore' );
		}

		/**
		 * Return shared MultisiteOptionStore instance (M1).
		 *
		 * @param bool $fresh Force fresh store instance.
		 * @return \WenPai\PluginCore\Storage\MultisiteOptionStore|null
		 */
		public static function store( $fresh = false ) {
			if ( ! $fresh && null !== self::$store ) {
				return self::$store;
			}
			if ( ! self::ensure_core_loaded() ) {
				return null;
			}
			$defaults    = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::defaults() : array();
			self::$store = new \WenPai\PluginCore\Storage\MultisiteOptionStore(
				'wpfonts',
				self::STORE_KEY,
				\WenPai\PluginCore\Storage\MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
				array(
					'defaults'      => $defaults,
					'constant_map'  => self::constant_map(),
					'autoload'      => false,
					'lock_meta_key' => '_network_locked',
				)
			);
			return self::$store;
		}

		/**
		 * Register tamper-protection and subsite deletion cleanup hooks.
		 *
		 * @return void
		 */
		public static function init() {
			if ( ! self::$hooks_registered && function_exists( 'add_filter' ) ) {
				add_filter( 'pre_update_option_wpfonts_settings', array( __CLASS__, 'enforce_subsite_save' ), 20, 2 );
				self::$hooks_registered = true;
			}
			self::register_cleanup_hook();
		}

		/**
		 * Register `wp_delete_site` cleanup hook via MultisiteOptionStore.
		 *
		 * @return void
		 */
		public static function register_cleanup_hook() {
			if ( self::$cleanup_registered ) {
				return;
			}
			$store = self::store();
			if ( null !== $store ) {
				$store->register_site_delete_cleanup( array( __CLASS__, 'cleanup_deleted_site_extras' ) );
				self::$cleanup_registered = true;
			}
		}

		/**
		 * Reset static state for isolated unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests() {
			self::$store              = null;
			self::$hooks_registered   = false;
			self::$cleanup_registered = false;
		}

		/**
		 * Clean legacy per-site WPFonts options when a subsite is deleted.
		 *
		 * @param int|object $blog_id Deleted blog ID or WP_Site object.
		 * @return void
		 */
		public static function cleanup_deleted_site_extras( $blog_id ) {
			$bid = is_object( $blog_id ) && isset( $blog_id->blog_id ) ? (int) $blog_id->blog_id : (int) $blog_id;
			if ( $bid <= 0 ) {
				return;
			}
			$keys = array(
				'wpfonts_settings',
				'wpfonts_api_key',
				'wpfonts_subset_secret',
				'wpfonts_packages',
				'wpfonts_windtype_optical_guard',
				'wpfonts_gs_slugs',
				'wpfonts_usage',
				'wpfonts_catalog_snapshot',
				'wpfonts_telemetry_opt_in',
				'wenpai_eco_services_wpfonts',
				self::STORE_KEY,
				'_wpfonts_demo_backup',
				'_wpfonts_demo_state',
				'_wpfonts_demo_seeded_at',
			);
			if ( class_exists( '\WenPai\PluginCore\Storage\OptionMergeHelper' ) ) {
				\WenPai\PluginCore\Storage\OptionMergeHelper::delete_site_options_for_blog( $bid, $keys );
			} elseif ( function_exists( 'delete_blog_option' ) ) {
				foreach ( $keys as $k ) {
					delete_blog_option( $bid, $k );
				}
			}
		}

		/**
		 * Map of option keys lockable via wp-config.php constants.
		 *
		 * @return array<string, string>
		 */
		public static function constant_map() {
			return array(
				'cdn_enabled'     => 'WPFONTS_CDN_ENABLED',
				'region'          => 'WPFONTS_REGION',
				'custom_cdn_host' => 'WPFONTS_CUSTOM_CDN_HOST',
				'subset'          => 'WPFONTS_SUBSET',
			);
		}

		/**
		 * Return all lockable field keys (public defaults + secret keys).
		 *
		 * @return string[]
		 */
		public static function lockable_keys() {
			$defaults = class_exists( 'WPFonts_Settings', false ) ? array_keys( WPFonts_Settings::defaults() ) : array();
			return array_values( array_unique( array_merge( $defaults, array( 'api_key', 'subset_secret' ) ) ) );
		}

		/**
		 * Whether Multisite network defaults are active.
		 *
		 * @return bool
		 */
		public static function is_network_enabled() {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) || ! function_exists( 'get_site_option' ) ) {
				return false;
			}
			$flag = get_site_option( self::NETWORK_ENABLE_OPTION, null );
			if ( null !== $flag && false !== $flag ) {
				return (bool) $flag && '0' !== (string) $flag;
			}
			$store = self::store();
			$raw   = null !== $store ? $store->read_raw( true ) : array();
			unset( $raw['_network_locked'] );
			return ! empty( $raw );
		}

		/**
		 * Return network-locked field keys.
		 *
		 * @return string[]
		 */
		public static function get_locked_keys() {
			if ( ! self::is_network_enabled() ) {
				return array();
			}
			$all_keys = self::lockable_keys();
			$store    = self::store();
			$net_raw  = null !== $store ? $store->read_raw( true ) : array();
			if ( isset( $net_raw['_network_locked'] ) && is_array( $net_raw['_network_locked'] ) ) {
				if ( in_array( '*', $net_raw['_network_locked'], true ) ) {
					return $all_keys;
				}
				return array_values( array_intersect( $all_keys, array_map( 'strval', $net_raw['_network_locked'] ) ) );
			}
			return array();
		}

		/**
		 * Update network-locked field keys.
		 *
		 * @param string[] $keys Keys to lock across subsites.
		 * @return bool
		 */
		public static function set_locked_keys( array $keys ) {
			$clean = array_values( array_unique( array_intersect( self::lockable_keys(), array_map( 'strval', $keys ) ) ) );
			$store = self::store();
			return null !== $store ? $store->set_network_locked_keys( $clean ) : false;
		}

		/**
		 * Check whether a specific field is locked by constant or network policy.
		 *
		 * @param string $key Field key.
		 * @return bool
		 */
		public static function is_key_locked( $key ) {
			$key    = (string) $key;
			$consts = self::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return true;
			}
			return in_array( $key, self::get_locked_keys(), true );
		}

		/**
		 * Whether subsite WPFonts menu policy is enabled on the network.
		 *
		 * @return bool
		 */
		public static function is_subsite_menu_hidden() {
			$store = self::store();
			if ( null !== $store ) {
				return $store->is_subsite_menu_hidden();
			}
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) || ! function_exists( 'get_site_option' ) ) {
				return false;
			}
			return (bool) get_site_option( 'wenpai_core_hide_subsite_menu_wpfonts', false );
		}

		/**
		 * Update subsite menu visibility flag.
		 *
		 * @param bool $hide Hide subsite menu when true.
		 * @return bool
		 */
		public static function set_subsite_menu_hidden( $hide ) {
			$store = self::store();
			return null !== $store ? $store->set_subsite_menu_hidden( (bool) $hide ) : false;
		}

		/**
		 * Whether the current site menu registration should be skipped.
		 *
		 * @return bool
		 */
		public static function should_hide_menu_for_current_site() {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return false;
			}
			$store = self::store();
			return null !== $store && $store->should_hide_subsite_menu();
		}

		/**
		 * Read network-level default settings merged onto WPFonts defaults.
		 *
		 * @return array<string, mixed>
		 */
		public static function read_network_values() {
			$defaults = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::defaults() : array();
			$store    = self::store();
			$raw      = null !== $store ? $store->read_raw( true ) : array();
			unset( $raw['_network_locked'] );
			return array_merge( $defaults, array_intersect_key( $raw, $defaults ) );
		}

		/**
		 * Save network-level default settings and optional network API key.
		 *
		 * @param array<string, mixed> $raw     Submitted network values.
		 * @param bool                 $enabled Whether network inheritance is enabled.
		 * @return bool
		 */
		public static function save_network_values( array $raw, $enabled = true ) {
			if ( function_exists( 'update_site_option' ) ) {
				update_site_option( self::NETWORK_ENABLE_OPTION, $enabled ? 1 : 0 );
			}
			$current                  = self::read_network_values();
			$next                     = $current;
			$next['cdn_enabled']      = ! empty( $raw['cdn_enabled'] ) ? 1 : 0;
			$next['region']           = class_exists( 'WPFonts_Link', false ) && isset( $raw['region'] ) ? WPFonts_Link::region( $raw['region'] ) : (string) $current['region'];
			$next['custom_cdn_host']  = class_exists( 'WPFonts_Link', false ) && isset( $raw['custom_cdn_host'] ) ? WPFonts_Link::clean_custom_host( $raw['custom_cdn_host'] ) : '';
			$next['subset']           = class_exists( 'WPFonts_Link', false ) && isset( $raw['subset'] ) ? WPFonts_Link::subset( $raw['subset'] ) : (string) $current['subset'];
			$next['family']           = class_exists( 'WPFonts_Link', false ) && isset( $raw['family'] ) ? WPFonts_Link::token( $raw['family'], 80 ) : (string) $current['family'];
			$next['conditional_load'] = ! empty( $raw['conditional_load'] ) ? 1 : 0;
			$next['precision_subset']       = ! empty( $raw['precision_subset'] ) ? 1 : 0;
			$next['precision_subset_scope'] = ( isset( $raw['precision_subset_scope'] ) && 'page' === strtolower( trim( (string) $raw['precision_subset_scope'] ) ) ) ? 'page' : 'headings';

			if ( function_exists( 'update_site_option' ) && function_exists( 'delete_site_option' ) && class_exists( 'WPFonts_Settings', false ) ) {
				if ( ! empty( $raw['clear_api_key'] ) ) {
					delete_site_option( WPFonts_Settings::KEY_OPTION );
				} elseif ( isset( $raw['api_key'] ) && '' !== trim( (string) $raw['api_key'] ) ) {
					$clean = WPFonts_Settings::clean_secret( $raw['api_key'] );
					if ( '' !== $clean ) {
						update_site_option( WPFonts_Settings::KEY_OPTION, $clean );
					}
				}
			}

			$store = self::store();
			return null !== $store ? $store->save( $next, true ) : false;
		}

		/**
		 * Resolve effective public settings for the current site.
		 *
		 * @param array<string, mixed> $local_saved Raw per-site `wpfonts_settings` option.
		 * @return array<string, mixed>
		 */
		public static function resolve_effective_settings( array $local_saved ) {
			$defaults = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::defaults() : array();
			$out      = array_merge( $defaults, $local_saved );

			if ( self::is_network_enabled() ) {
				$store   = self::store();
				$net_raw = null !== $store ? $store->read_raw( true ) : array();
				unset( $net_raw['_network_locked'] );
				$net_vals = array_intersect_key( $net_raw, $defaults );
				$locked   = self::get_locked_keys();

				$out = array_merge( $defaults, $net_vals );
				foreach ( $local_saved as $k => $v ) {
					if ( in_array( (string) $k, $locked, true ) ) {
						continue;
					}
					$out[ $k ] = $v;
				}
			}

			foreach ( self::constant_map() as $opt_k => $const_name ) {
				if ( defined( $const_name ) ) {
					$out[ $opt_k ] = constant( $const_name );
				}
			}

			return $out;
		}

		/**
		 * Resolve effective secret (`wpfonts_api_key` or `wpfonts_subset_secret`) across site and network.
		 *
		 * @param string $option_name Option name.
		 * @param string $local_val   Sanitized per-site value.
		 * @param string $lock_key    Lock key (`api_key` or `subset_secret`).
		 * @return string
		 */
		public static function resolve_secret( $option_name, $local_val, $lock_key ) {
			$local_val = (string) $local_val;
			if ( ! self::is_network_enabled() || ! function_exists( 'get_site_option' ) ) {
				return $local_val;
			}
			$net_val = get_site_option( $option_name, '' );
			$net_val = is_string( $net_val ) ? $net_val : '';
			if ( self::is_key_locked( $lock_key ) ) {
				return '' !== $net_val ? $net_val : $local_val;
			}
			return '' !== $local_val ? $local_val : $net_val;
		}

		/**
		 * Prevent subsite saves from mutating network-locked or constant-locked keys.
		 *
		 * @param mixed $new_value Candidate new option value.
		 * @param mixed $old_value Existing option value.
		 * @return mixed
		 */
		public static function enforce_subsite_save( $new_value, $old_value ) {
			if ( class_exists( 'WPFonts_Demo_Fixtures', false ) && WPFonts_Demo_Fixtures::is_restoring() ) {
				return $new_value;
			}
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return $new_value;
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return $new_value;
			}
			if ( ! is_array( $new_value ) ) {
				return $new_value;
			}
			$old_arr = is_array( $old_value ) ? $old_value : array();
			$net_raw = self::is_network_enabled() && null !== self::store() ? self::store()->read_raw( true ) : array();
			foreach ( array_keys( $new_value ) as $k ) {
				$k_str = (string) $k;
				if ( self::is_key_locked( $k_str ) ) {
					if ( array_key_exists( $k_str, $old_arr ) ) {
						$new_value[ $k_str ] = $old_arr[ $k_str ];
					} elseif ( array_key_exists( $k_str, $net_raw ) ) {
						$new_value[ $k_str ] = $net_raw[ $k_str ];
					} else {
						unset( $new_value[ $k_str ] );
					}
				}
			}
			$store = self::store();
			if ( null !== $store ) {
				$store->save( $new_value, false );
			}
			return $new_value;
		}
	}
}
