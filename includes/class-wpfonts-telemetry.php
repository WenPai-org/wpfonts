<?php
/**
 * D-54 Help Page opt-in zero-PII UsageBeacon & SuiteRegistrar controller for WPFonts.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Telemetry', false ) ) {

	/**
	 * SuiteRegistrar registration and strictly opt-in anonymous telemetry handler.
	 */
	final class WPFonts_Telemetry {

		const OPT_IN_OPTION = 'wpfonts_telemetry_opt_in';
		const POST_ACTION   = 'wpfonts_save_telemetry';
		const NONCE_ACTION  = 'wpfonts_telemetry_opt_in';
		const ENDPOINT_URL  = 'https://updates.wenpai.net/api/v1/telemetry';
		const CRON_HOOK     = 'wenpai_core_usage_beacon_wpfonts';

		/** @var bool */
		private static $initialized = false;

		/**
		 * Register admin-post toggle handler.
		 *
		 * @return void
		 */
		public static function init() {
			if ( self::$initialized || ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'admin_post_' . self::POST_ACTION, array( __CLASS__, 'handle_post_save' ) );
			self::$initialized = true;
		}

		/**
		 * Clear scheduled usage beacon cron on plugin deactivation.
		 *
		 * @return void
		 */
		public static function deactivate() {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
		}

		/**
		 * Reset static state for unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests() {
			self::$initialized = false;
		}

		/**
		 * Whether anonymous telemetry is explicitly opted in (strictly false by default).
		 *
		 * @return bool
		 */
		public static function is_opted_in() {
			$val = function_exists( 'get_option' ) ? get_option( self::OPT_IN_OPTION, false ) : false;
			if ( is_bool( $val ) ) {
				return $val;
			}
			if ( is_int( $val ) ) {
				return 1 === $val;
			}
			if ( is_string( $val ) ) {
				return in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true );
			}
			return false;
		}

		/**
		 * Persist opt-in preference and sync EcoServiceGuard + UsageBeacon cron.
		 *
		 * @param bool $enabled Whether opt-in is enabled.
		 * @return bool
		 */
		public static function set_opt_in( $enabled ) {
			$on = (bool) $enabled;
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPT_IN_OPTION, $on ? 1 : 0, false );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) && class_exists( '\WenPai\PluginCore\Telemetry\UsageBeacon' ) ) {
				( new \WenPai\PluginCore\Ecosystem\EcoServiceGuard( 'wpfonts', array( \WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID ) ) )
					->set_service_enabled( \WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID, $on );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( 'wpfonts' );
				if ( null !== $beacon ) {
					$beacon->register_cron();
				}
			}
			return true;
		}

		/**
		 * Register WPFonts with SuiteRegistrar (M1 + UsageBeacon).
		 *
		 * @return bool
		 */
		public static function register_suite() {
			if ( class_exists( 'WPFonts_Ecosystem', false ) ) {
				WPFonts_Ecosystem::ensure_core_loaded();
			}
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				$loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
				if ( is_readable( $loader ) ) {
					require_once $loader;
				}
				if ( function_exists( 'wenpai_plugin_core_boot' ) ) {
					wenpai_plugin_core_boot();
				}
			}
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				return false;
			}

			\WenPai\PluginCore\Ecosystem\SuiteRegistrar::register(
				array(
					'slug'              => 'wpfonts',
					'name'              => '文派字库',
					'plugin_name'       => 'WPFonts',
					'version'           => defined( 'WPFONTS_VERSION' ) ? (string) WPFONTS_VERSION : '1.3.0',
					'homepage_url'      => 'https://wpcy.com/fonts',
					'docs_url'          => 'https://wpcy.com/document',
					'support_url'       => 'https://meta.cyberforums.com/new-topic?category_id=2&tags=wpfonts',
					'multisite_profile' => 'M1',
					'store'             => class_exists( 'WPFonts_Multisite_Store', false ) ? WPFonts_Multisite_Store::store() : null,
					'diagnostics'       => array( __CLASS__, 'diagnostics_payload' ),
					'status'            => array( __CLASS__, 'suite_status_payload' ),
					'telemetry'         => self::beacon_spec(),
				)
			);

			return true;
		}

		/**
		 * UsageBeacon specification (zero-PII).
		 *
		 * @return array<string, mixed>
		 */
		public static function beacon_spec() {
			return array(
				'endpoint'          => self::ENDPOINT_URL,
				'opt_in_option'     => self::OPT_IN_OPTION,
				'features_callback' => array( __CLASS__, 'enabled_features' ),
			);
		}

		/**
		 * Return secret-free enabled feature flags for anonymous UsageBeacon.
		 *
		 * @return string[]
		 */
		public static function enabled_features() {
			$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
			$features = array();
			if ( ! empty( $settings['cdn_enabled'] ) ) {
				$features[] = 'windfonts_cdn';
				$features[] = 'region_' . sanitize_key( isset( $settings['region'] ) ? (string) $settings['region'] : 'cn' );
			} else {
				$features[] = 'system_fonts_only';
			}
			if ( ! empty( $settings['conditional_load'] ) ) {
				$features[] = 'conditional_load';
			}
			if ( ! empty( $settings['precision_subset'] ) ) {
				$features[] = 'precision_subset';
			}
			if ( class_exists( 'WPFonts_Packages', false ) && 'active' === WPFonts_Packages::presence() ) {
				$features[] = 'local_packages';
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				$features[] = 'multisite_m1';
			}
			return $features;
		}

		/**
		 * SuiteRegistrar diagnostics callback.
		 *
		 * @return array<string, mixed>
		 */
		public static function diagnostics_payload() {
			$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
			$cdn_on   = ! empty( $settings['cdn_enabled'] );
			$region   = isset( $settings['region'] ) ? (string) $settings['region'] : 'cn';
			return array(
				'version' => defined( 'WPFONTS_VERSION' ) ? (string) WPFONTS_VERSION : '1.3.0',
				'health'  => 'ok',
				'summary' => $cdn_on ? sprintf( '文风云已开启（%s）', $region ) : '系统字体运行中',
				'details' => array(
					'cdn_enabled'      => $cdn_on,
					'region'           => $region,
					'precision_subset' => ! empty( $settings['precision_subset'] ),
				),
			);
		}

		/**
		 * SuiteRegistrar service status callback.
		 *
		 * @return array<string, mixed>
		 */
		public static function suite_status_payload() {
			$diag = self::diagnostics_payload();
			return array(
				'status'       => 'ok',
				'summary'      => (string) $diag['summary'],
				'action_label' => __( '设置', 'wpfonts' ),
				'action_url'   => function_exists( 'admin_url' ) ? admin_url( 'options-general.php?page=wpfonts' ) : '',
			);
		}

		/**
		 * Build D-54 `telemetry_opt_in` config for `Wenpai_Admin_UI::help_page_html()`.
		 *
		 * @param array<string, mixed> $display Suite display metadata.
		 * @return array<string, mixed>
		 */
		public static function help_page_config( array $display ) {
			$action_url = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$nonce      = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::NONCE_ACTION ) : '';
			return array(
				'enabled'        => self::is_opted_in(),
				'option_name'    => self::OPT_IN_OPTION,
				'action_url'     => $action_url,
				'ajax_action'    => self::POST_ACTION,
				'nonce'          => $nonce,
				'nonce_name'     => '_wpnonce',
				'endpoint_label' => 'updates.wenpai.net',
				'whitelabel'     => ! empty( $display['whitelabel'] ),
				'hide_links'     => ! empty( $display['hide_links'] ),
			);
		}

		/**
		 * Handle D-54 telemetry opt-in form submission.
		 *
		 * @return void
		 */
		public static function handle_post_save() {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				if ( function_exists( 'wp_die' ) ) {
					wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
				}
				return;
			}
			if ( function_exists( 'check_admin_referer' ) ) {
				check_admin_referer( self::NONCE_ACTION );
			}
			$raw     = isset( $_POST[ self::OPT_IN_OPTION ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::OPT_IN_OPTION ] ) ) : '0';
			$enabled = in_array( strtolower( trim( $raw ) ), array( '1', 'true', 'yes', 'on' ), true );
			self::set_opt_in( $enabled );

			$target = class_exists( 'Wenpai_Admin_Menu', false )
				? (string) Wenpai_Admin_Menu::url( 'wpfonts', array( 'tab' => 'help', 'settings-updated' => 'true' ) )
				: ( function_exists( 'admin_url' ) ? admin_url( 'options-general.php?page=wpfonts&tab=help' ) : 'options-general.php?page=wpfonts&tab=help' );
			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $target );
			}
			if ( ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
				exit;
			}
		}
	}
}
