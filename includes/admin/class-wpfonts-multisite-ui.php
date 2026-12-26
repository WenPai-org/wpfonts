<?php
/**
 * Multisite M1 Network Admin workbench & provenance UI helpers for WPFonts (MULTISITE-STD-2026-20).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Multisite_UI', false ) ) {

	/**
	 * Network Admin settings screen and subsite scope/provenance helpers.
	 */
	final class WPFonts_Multisite_UI {

		const NETWORK_SLUG = 'wpfonts-network';
		const SAVE_ACTION  = 'wpfonts_save_network';

		/**
		 * Register Network Admin hooks.
		 *
		 * @return void
		 */
		public function init() {
			if ( ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'network_admin_menu', array( $this, 'register_network_menu' ) );
			add_action( 'network_admin_edit_' . self::SAVE_ACTION, array( $this, 'handle_network_save' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_network_assets' ) );
		}

		/**
		 * Register Network Admin Settings submenu.
		 *
		 * @return void
		 */
		public function register_network_menu() {
			if ( function_exists( 'add_submenu_page' ) ) {
				add_submenu_page(
					'settings.php',
					__( '文派字库', 'wpfonts' ),
					__( '字库', 'wpfonts' ),
					'manage_network_options',
					self::NETWORK_SLUG,
					array( $this, 'render_network_page' )
				);
			}
		}

		/**
		 * Enqueue wenpai-admin-ui kit on the Network Admin page.
		 *
		 * @return void
		 */
		public function enqueue_network_assets() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
			$page = isset( $_GET['page'] ) ? sanitize_key( (string) $_GET['page'] ) : '';
			if ( self::NETWORK_SLUG !== $page ) {
				return;
			}
			self::ensure_kit_loaded();
			if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
				Wenpai_Admin_Loader::enqueue( array( 'full' => true, 'body' => 'wpfonts-admin' ) );
			}
		}

		/**
		 * Ensure wenpai-admin-ui is booted.
		 *
		 * @return void
		 */
		private static function ensure_kit_loaded() {
			if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
				wenpai_admin_ui_boot();
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) && defined( 'WPFONTS_DIR_PATH' ) && is_readable( WPFONTS_DIR_PATH . 'lib/wenpai-admin-ui/php/load.php' ) ) {
				require_once WPFONTS_DIR_PATH . 'lib/wenpai-admin-ui/php/load.php';
			}
		}

		/**
		 * Build Network Admin URL for WPFonts.
		 *
		 * @param array<string, string> $args Optional query args.
		 * @return string
		 */
		public static function network_settings_url( array $args = array() ) {
			$query = array_merge( array( 'page' => self::NETWORK_SLUG ), $args );
			if ( function_exists( 'network_admin_url' ) && function_exists( 'add_query_arg' ) ) {
				return (string) add_query_arg( $query, network_admin_url( 'settings.php' ) );
			}
			return 'settings.php?' . http_build_query( $query );
		}

		/**
		 * Catalog of M1 network-lockable fields.
		 *
		 * @return array<string, array{label: string, meta: string}>
		 */
		public static function lock_catalog() {
			return array(
				'cdn_enabled'      => array( 'label' => __( '文风云', 'wpfonts' ), 'meta' => __( '云端开关', 'wpfonts' ) ),
				'region'           => array( 'label' => __( '加速节点区域', 'wpfonts' ), 'meta' => __( '线路分发', 'wpfonts' ) ),
				'custom_cdn_host'  => array( 'label' => __( '企业自定义域名', 'wpfonts' ), 'meta' => __( '线路分发', 'wpfonts' ) ),
				'subset'           => array( 'label' => __( '默认字符范围', 'wpfonts' ), 'meta' => __( '字体分片', 'wpfonts' ) ),
				'family'           => array( 'label' => __( '默认字体标识', 'wpfonts' ), 'meta' => __( '字族配置', 'wpfonts' ) ),
				'conditional_load' => array( 'label' => __( '按页面按需加载', 'wpfonts' ), 'meta' => __( '加载加速', 'wpfonts' ) ),
				'precision_subset' => array( 'label' => __( '标题与导航精准子集', 'wpfonts' ), 'meta' => __( '加载加速', 'wpfonts' ) ),
				'api_key'          => array( 'label' => __( '文风 API Key', 'wpfonts' ), 'meta' => __( '授权凭证', 'wpfonts' ) ),
			);
		}

		/**
		 * Resolve field provenance source on a subsite.
		 *
		 * @param string $key Field key.
		 * @return string constant|network_locked|site_override|network_default
		 */
		/**
		 * Return all field keys locked read-only on the current subsite.
		 *
		 * @return string[]
		 */
		public static function locked_field_keys() {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) || ( function_exists( 'is_network_admin' ) && is_network_admin() ) ) {
				return array();
			}
			if ( ! WPFonts_Multisite_Store::is_network_enabled() ) {
				return array();
			}
			$out = array();
			foreach ( array_keys( self::lock_catalog() ) as $k ) {
				$src = self::field_provenance( (string) $k );
				if ( 'network_locked' === $src || 'constant' === $src ) {
					$out[] = (string) $k;
				}
			}
			return $out;
		}

		/**
		 * Render a kit switch control with native checkbox fallback.
		 *
		 * @param string $id      Control ID.
		 * @param string $name    Input name.
		 * @param bool   $checked Checked state.
		 * @return string
		 */
		private static function switch_control_html( $id, $name, $checked ) {
			if ( class_exists( 'Wenpai_Admin_Settings', false ) && method_exists( 'Wenpai_Admin_Settings', 'switch_html' ) ) {
				return Wenpai_Admin_Settings::switch_html(
					array(
						'id'      => $id,
						'name'    => $name,
						'checked' => (bool) $checked,
						'on'      => __( '已开启', 'wpfonts' ),
						'off'     => __( '未开启', 'wpfonts' ),
					)
				);
			}
			return '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />'
				. '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $checked, true, false ) . ' />';
		}

		public static function field_provenance( $key ) {
			$key    = (string) $key;
			$consts = WPFonts_Multisite_Store::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return 'constant';
			}
			if ( WPFonts_Multisite_Store::is_key_locked( $key ) ) {
				return 'network_locked';
			}
			$local = function_exists( 'get_option' ) ? get_option( WPFonts_Settings::OPTION, array() ) : array();
			if ( is_array( $local ) && array_key_exists( $key, $local ) ) {
				$net       = WPFonts_Multisite_Store::read_network_values();
				$enc_local = function_exists( 'wp_json_encode' ) ? wp_json_encode( $local[ $key ] ) : json_encode( $local[ $key ] );
				$enc_net   = array_key_exists( $key, $net ) ? ( function_exists( 'wp_json_encode' ) ? wp_json_encode( $net[ $key ] ) : json_encode( $net[ $key ] ) ) : null;
				if ( null === $enc_net || $enc_local !== $enc_net ) {
					return 'site_override';
				}
			}
			return 'network_default';
		}

		/**
		 * Summarize locked, inherited, and overridden counts for the subsite scope banner.
		 *
		 * @param string[] $keys Optional subset of keys.
		 * @return array{locked: int, inherited: int, overridden: int}
		 */
		public static function provenance_summary( array $keys = array() ) {
			$target = ! empty( $keys ) ? $keys : array_keys( self::lock_catalog() );
			$counts = array( 'locked' => 0, 'inherited' => 0, 'overridden' => 0 );
			foreach ( $target as $k ) {
				$src = self::field_provenance( (string) $k );
				if ( 'constant' === $src || 'network_locked' === $src ) {
					++$counts['locked'];
				} elseif ( 'site_override' === $src ) {
					++$counts['overridden'];
				} else {
					++$counts['inherited'];
				}
			}
			return $counts;
		}

		/**
		 * Render Multisite scope banner on Network Admin or subsite settings.
		 *
		 * @param bool     $is_network True when rendering Network Admin screen.
		 * @param string[] $keys       Optional keys for summary counts.
		 * @return void
		 */
		public static function render_scope_banner( $is_network = false, array $keys = array() ) {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			self::ensure_kit_loaded();
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'multisite_scope_banner' ) ) {
				return;
			}
			if ( $is_network ) {
				Wenpai_Admin_UI::multisite_scope_banner( array( 'scope' => 'network' ) );
				return;
			}
			$summary = self::provenance_summary( $keys );
			Wenpai_Admin_UI::multisite_scope_banner(
				array(
					'scope'           => 'site',
					'locked_count'    => $summary['locked'],
					'inherited_count' => $summary['inherited'],
					'network_url'     => self::network_settings_url(),
				)
			);
		}

		/**
		 * Return provenance badge HTML on Multisite subsite screens (empty on single-site).
		 *
		 * @param string $key Field key.
		 * @return string
		 */
		public static function provenance_badge_html( $key ) {
			if ( '' === (string) $key || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return '';
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return '';
			}
			self::ensure_kit_loaded();
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'field_provenance_badge_html' ) ) {
				return '';
			}
			$source = self::field_provenance( (string) $key );
			$labels = array(
				'constant'        => __( '由 wp-config.php 锁定', 'wpfonts' ),
				'network_locked'  => __( '全网锁定', 'wpfonts' ),
				'network_default' => __( '继承全网', 'wpfonts' ),
				'site_override'   => __( '子站自定义', 'wpfonts' ),
			);
			return ' ' . Wenpai_Admin_UI::field_provenance_badge_html(
				$source,
				array(
					'label'     => isset( $labels[ $source ] ) ? $labels[ $source ] : '',
					'field_key' => (string) $key,
				)
			);
		}

		/**
		 * Render inline network lock toggle pill HTML.
		 *
		 * @param string $key      Field key.
		 * @param bool   $disabled Disabled when constant-locked.
		 * @return string
		 */
		public static function network_lock_toggle_html( $key, $disabled = false ) {
			self::ensure_kit_loaded();
			if ( '' === (string) $key || ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'network_lock_toggle_html' ) ) {
				return '';
			}
			$locked = in_array( (string) $key, WPFonts_Multisite_Store::get_locked_keys(), true );
			return Wenpai_Admin_UI::network_lock_toggle_html(
				(string) $key,
				$locked,
				'_wenpai_locked_keys[]',
				array( 'disabled' => (bool) $disabled )
			);
		}

		/**
		 * Render Network Admin `.wenpai-app` settings screen.
		 *
		 * @return void
		 */
		public function render_network_page() {
			if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_network_options' ) ) {
				return;
			}
			self::ensure_kit_loaded();
			$net         = WPFonts_Multisite_Store::read_network_values();
			$net_enabled = WPFonts_Multisite_Store::is_network_enabled();
			$action_url  = function_exists( 'network_admin_url' )
				? network_admin_url( 'edit.php?action=' . self::SAVE_ACTION )
				: 'edit.php?action=' . self::SAVE_ACTION;

			$display = array(
				'brand'        => '',
				'feedback_url' => '',
				'docs_url'     => '',
				'whitelabel'   => defined( 'WPCY_WHITELABEL' ) && WPCY_WHITELABEL,
				'hide_links'   => defined( 'WPCY_WHITELABEL' ) && WPCY_WHITELABEL,
			);
			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'wenpai_plugin_display', $display, 'wpfonts' );
				if ( is_array( $filtered ) ) {
					$display = array_merge( $display, $filtered );
				}
			}
			$wl    = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
			$title = ! empty( $display['brand'] ) && is_string( $display['brand'] ) ? (string) $display['brand'] : __( '文派字库', 'wpfonts' );
			$shell = array(
				'slug'           => 'wpfonts',
				'name'           => $title,
				'row_icon_style' => 'bare',
				'whitelabel'     => $wl,
				'current'        => 'network',
				'version'        => ( $wl ? $title : 'WPFonts' ) . ' ' . ( defined( 'WPFONTS_VERSION' ) ? WPFONTS_VERSION : '1.3.0' ),
				'doc_url'        => ! empty( $display['docs_url'] ) ? (string) $display['docs_url'] : ( $wl ? '' : 'https://wpcy.com/fonts' ),
				'doc_label'      => __( '使用文档', 'wpfonts' ),
				'feedback_url'   => ! empty( $display['feedback_url'] ) ? (string) $display['feedback_url'] : ( $wl ? '' : 'https://wpcy.com/support' ),
				'feedback_label' => __( '反馈', 'wpfonts' ),
				'tabs'           => array(
					array( 'id' => 'network', 'label' => __( '多站点', 'wpfonts' ), 'url' => self::network_settings_url() ),
				),
			);

			Wenpai_Admin_Shell::open( $shell );
			Wenpai_Admin_Shell::page_head( __( '文派多站点网络配置', 'wpfonts' ), __( '统一配置全网默认节点、字符范围与子站锁定策略。', 'wpfonts' ) );

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query flag.
			if ( ! empty( $_GET['updated'] ) ) {
				Wenpai_Admin_UI::notice( array( 'level' => 'ok', 'text' => __( '文派多站点网络配置已保存。', 'wpfonts' ) ) );
			}

			echo '<div class="wenpai-stack">';
			self::render_scope_banner( true );

			echo '<form method="post" action="' . esc_url( $action_url ) . '" id="wpfonts-network-form" class="wenpai-stack">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( self::SAVE_ACTION );
			}

			Wenpai_Admin_UI::card_open( array( 'title' => __( '网络策略与子站菜单可见性', 'wpfonts' ), 'tile' => false ) );
			echo Wenpai_Admin_UI::row_html(
				array(
					'icon'         => 'cloud',
					'icon_style'   => 'bare',
					'title'        => __( '文派多站点默认配置', 'wpfonts' ),
					'desc'         => __( '开启后，各子站默认继承下方文风云线路与字符范围策略。', 'wpfonts' ),
					'control_html' => self::switch_control_html( 'wpfonts_network_enabled', 'wpfonts_network_enabled', $net_enabled ),
				)
			);
			if ( method_exists( 'Wenpai_Admin_UI', 'network_hide_subsite_menu_row' ) ) {
				Wenpai_Admin_UI::network_hide_subsite_menu_row(
					array(
						'checked' => WPFonts_Multisite_Store::is_subsite_menu_hidden(),
					)
				);
			}
			Wenpai_Admin_UI::card_close();

			$net_region = isset( $net['region'] ) ? (string) $net['region'] : 'cn';
			if ( ! in_array( $net_region, array( 'cn', 'hk', 'en', 'jp' ), true ) ) {
				$net_region = 'cn';
			}
			Wenpai_Admin_UI::card_open( array( 'title' => __( '全网默认字体线路与字段锁定', 'wpfonts' ), 'tile' => false ) );
			echo Wenpai_Admin_UI::row_html(
				array(
					'title'        => __( '文风云', 'wpfonts' ),
					'control_html' => '<span class="wenpai-row-actions">'
						. self::switch_control_html( 'wpfonts-net-cdn-enabled', 'wpfonts_net[cdn_enabled]', ! empty( $net['cdn_enabled'] ) )
						. ' ' . self::network_lock_toggle_html( 'cdn_enabled', defined( 'WPFONTS_CDN_ENABLED' ) )
						. '</span>',
				)
			);
			echo Wenpai_Admin_UI::row_html(
				array(
					'title'        => __( '加速节点区域', 'wpfonts' ),
					'control_html' => '<span class="wenpai-row-actions">' . Wenpai_Admin_UI::seg_radio_html(
						array(
							'name'  => 'wpfonts_net[region]',
							'value' => $net_region,
							'label' => __( '加速节点区域', 'wpfonts' ),
							'items' => array(
								'cn' => __( '中国大陆', 'wpfonts' ),
								'hk' => __( '中国香港', 'wpfonts' ),
								'en' => __( '国际', 'wpfonts' ),
								'jp' => __( '日本', 'wpfonts' ),
							),
						)
					) . ' ' . self::network_lock_toggle_html( 'region', defined( 'WPFONTS_REGION' ) ) . '</span>',
				)
			);
			echo Wenpai_Admin_UI::row_html(
				array(
					'title'        => __( '默认字符范围', 'wpfonts' ),
					'control_html' => '<span class="wenpai-row-actions">' . Wenpai_Admin_UI::seg_radio_html(
						array(
							'name'  => 'wpfonts_net[subset]',
							'value' => (string) $net['subset'],
							'label' => __( '默认字符范围', 'wpfonts' ),
							'items' => array(
								'zh-common' => __( '常用中文', 'wpfonts' ),
								'full'      => __( '全量中文', 'wpfonts' ),
								'en'        => __( '拉丁西文', 'wpfonts' ),
							),
						)
					) . ' ' . self::network_lock_toggle_html( 'subset', defined( 'WPFONTS_SUBSET' ) ) . '</span>',
				)
			);
			echo Wenpai_Admin_UI::row_html(
				array(
					'title'        => __( '全网文风 API Key', 'wpfonts' ),
					'desc'         => __( '留空保持不变。', 'wpfonts' ),
					'control_html' => '<span class="wenpai-row-actions"><input type="password" name="wpfonts_net[api_key]" value="" autocomplete="new-password" data-wenpai-secret="1" /> '
						. self::network_lock_toggle_html( 'api_key' ) . '</span>',
				)
			);
			echo Wenpai_Admin_UI::row_html(
				array(
					'title'        => __( '按页面按需加载', 'wpfonts' ),
					'control_html' => '<span class="wenpai-row-actions">'
						. self::switch_control_html( 'wpfonts-net-cond-load', 'wpfonts_net[conditional_load]', ! empty( $net['conditional_load'] ) )
						. ' ' . self::network_lock_toggle_html( 'conditional_load' )
						. '</span>',
				)
			);
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::savebar( array( 'message' => __( '有未保存的文派多站点策略更改', 'wpfonts' ), 'submit_label' => __( '保存网络设置', 'wpfonts' ) ) );
			echo '</form></div>';
			Wenpai_Admin_Shell::close( $shell );
		}

		/**
		 * Handle Network Admin form submission.
		 *
		 * @return void
		 */
		public function handle_network_save() {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
				if ( function_exists( 'wp_die' ) ) {
					wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
				}
				return;
			}
			if ( function_exists( 'check_admin_referer' ) ) {
				check_admin_referer( self::SAVE_ACTION );
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in save_network_values().
			$raw     = isset( $_POST['wpfonts_net'] ) && is_array( $_POST['wpfonts_net'] ) ? wp_unslash( $_POST['wpfonts_net'] ) : array();
			$enabled = isset( $_POST['wpfonts_network_enabled'] ) && '1' === (string) $_POST['wpfonts_network_enabled'];
			WPFonts_Multisite_Store::save_network_values( $raw, $enabled );

			$locked = isset( $_POST['_wenpai_locked_keys'] ) && is_array( $_POST['_wenpai_locked_keys'] )
				? array_map( 'sanitize_key', wp_unslash( $_POST['_wenpai_locked_keys'] ) )
				: array();
			WPFonts_Multisite_Store::set_locked_keys( $locked );

			$hide_menu = isset( $_POST['_wenpai_hide_subsite_menu'] ) && '1' === (string) $_POST['_wenpai_hide_subsite_menu'];
			WPFonts_Multisite_Store::set_subsite_menu_hidden( $hide_menu );

			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( self::network_settings_url( array( 'updated' => 'true' ) ) );
			}
			if ( ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
				exit;
			}
		}
	}
}
