<?php
/**
 * WPFonts Admin hooks, menu, settings registration, and AJAX handlers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Hooks_Trait {

	/**
	 * Settings submenu. The left menu uses the feature name; the browser title is the brand.
	 *
	 * Note: vendored wenpai-admin-ui is aligned to 0.15.0; when WP-China-Yes 4.0+
	 * or another plugin bundles a newer kit copy, the highest version wins
	 * wenpai_admin_ui_boot() and applies wenpai_admin_ui_suite_parent_slug.
	 *
	 * @return void
	 */
	public static function register_menu() {
		if ( class_exists( 'WPFonts_Multisite_Store', false ) && WPFonts_Multisite_Store::should_hide_menu_for_current_site() ) {
			return;
		}
		self::boot();
		if ( ! class_exists( 'Wenpai_Admin_Menu', false ) ) {
			return;
		}
		$menu_args = array(
			'slug'   => 'wpfonts',
			'label'  => __( '字库', 'wpfonts' ),
			'title'  => __( '文派字库', 'wpfonts' ),
			'render' => array( __CLASS__, 'render' ),
		);
		$display = self::suite_display();
		if ( '' !== $display['brand'] ) {
			$menu_args['title'] = self::display_title( $display );
		}
		Wenpai_Admin_Menu::register( $menu_args );
	}

	/**
	 * Report live WPFonts status to WP-China-Yes 4.0 Services screen (`windfonts` / `wpfonts`).
	 *
	 * Non-intrusive suite hook: returns whether 文风云 is enabled, the selected
	 * CDN node, and the count of enabled cloud/package fonts without altering
	 * WPFonts' own admin UI.
	 *
	 * @param mixed $status        Existing service status map.
	 * @param array $wpcy_settings WPCY settings snapshot (unused).
	 * @return array<string, mixed>
	 */
	public static function filter_wpcy_service_status( $status, $wpcy_settings = array() ) {
		unset( $wpcy_settings );
		if ( ! is_array( $status ) ) {
			$status = array();
		}

		$settings   = WPFonts_Settings::get();
		$cdn_on     = ! empty( $settings['cdn_enabled'] );
		$region     = WPFonts_Link::region( isset( $settings['region'] ) ? $settings['region'] : 'cn' );
		$host       = WPFonts_Link::host( $region, $settings );
		$node_names = self::region_labels();
		$custom     = WPFonts_Link::clean_custom_host( isset( $settings['custom_cdn_host'] ) ? $settings['custom_cdn_host'] : '' );
		$node_label = '' !== $custom
			? __( '自定义域名', 'wpfonts' ) . '（' . $host . '）'
			: ( isset( $node_names[ $region ] ) ? $node_names[ $region ] . '（' . $host . '）' : $host );

		$counts      = self::active_font_counts( $settings );
		$cloud_count = $counts['cloud'];
		$pkg_count   = $counts['packages'];
		$font_count  = $counts['total'];
		$gf_active   = class_exists( 'WPFonts_Google_Fonts', false )
			? WPFonts_Google_Fonts::is_enabled( $settings )
			: ( ! ( defined( 'WENPAI_OFFLINE_MODE' ) && WENPAI_OFFLINE_MODE ) && ( ! array_key_exists( 'google_fonts_accel', $settings ) || ! empty( $settings['google_fonts_accel'] ) ) );
		$gf_mirror   = isset( $settings['google_fonts_mirror'] ) ? (string) $settings['google_fonts_mirror'] : 'admincdn';
		$gf_host     = class_exists( 'WPFonts_Google_Fonts', false )
			? WPFonts_Google_Fonts::mirror_host( $gf_mirror )
			: 'googlefonts.admincdn.com';
		$gf_suffix   = $gf_active ? ' · ' . __( 'Google Fonts 加速已开启', 'wpfonts' ) : '';

		if ( $cdn_on && $cloud_count > 0 ) {
			$pill    = __( '文风云已开启', 'wpfonts' );
			$state   = 'ok';
			$summary = sprintf(
				/* translators: 1: selected CDN node label, 2: total enabled webfont count. */
				__( '文风云已开启 · 节点 %1$s · 已启用字体 %2$d 款', 'wpfonts' ),
				$node_label,
				$font_count
			) . $gf_suffix;
		} elseif ( $cdn_on ) {
			$pill    = __( '待选字体', 'wpfonts' );
			$state   = 'warn';
			$summary = sprintf(
				/* translators: 1: selected CDN node label, 2: total enabled webfont count. */
				__( '文风云已开启 · 节点 %1$s · 已启用字体 %2$d 款（待选择云端字体）', 'wpfonts' ),
				$node_label,
				$font_count
			) . $gf_suffix;
		} elseif ( $pkg_count > 0 ) {
			$pill    = __( '文风字体包', 'wpfonts' );
			$state   = 'ok';
			$summary = sprintf(
				/* translators: 1: selected CDN node label, 2: enabled local font package count. */
				__( '文风云未开启（所选节点 %1$s） · 已启用字体 %2$d 款', 'wpfonts' ),
				$node_label,
				$font_count
			) . $gf_suffix;
		} elseif ( $gf_active ) {
			$pill    = __( '已接管', 'wpfonts' );
			$state   = 'ok';
			$summary = sprintf(
				/* translators: 1: Google Fonts mirror host, 2: selected CDN node label. */
				__( 'Google Fonts 加速已开启（%1$s） · 文风云未开启（所选节点 %2$s） · 已启用字体 0 款（系统字体）', 'wpfonts' ),
				$gf_host,
				$node_label
			);
		} else {
			$pill    = __( '系统字体', 'wpfonts' );
			$state   = 'ok';
			$summary = sprintf(
				/* translators: %s: selected CDN node label. */
				__( '文风云未开启（所选节点 %s） · 已启用字体 0 款（系统字体）', 'wpfonts' ),
				$node_label
			);
		}

		$report = array(
			'summary'      => $summary,
			'pill'         => $pill,
			'state'        => $state,
			'action_label' => __( '设置', 'wpfonts' ),
			'action_url'   => self::page_url(),
		);

		$status['windfonts'] = $report;
		$status['wpfonts']   = $report;

		return $status;
	}

	/**
	 * Read optional suite-wide white-label brand/URL overrides from WPCY 4.0.
	 *
	 * Returns empty strings when no white-label filter overrides defaults,
	 * preserving WPFonts' human-approved brand and links verbatim.
	 *
	 * @return array{brand:string,plugin_name:string,feedback_url:string,docs_url:string,whitelabel:bool,hide_links:bool}
	 */
	private static function suite_display() {
		$const_wl = ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) )
			|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
		$defaults = array(
			'brand'        => '',
			'plugin_name'  => '',
			'feedback_url' => '',
			'docs_url'     => '',
			'whitelabel'   => $const_wl,
			'hide_links'   => $const_wl,
		);
		if ( ! function_exists( 'apply_filters' ) ) {
			return $defaults;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite contract.
		$filtered = apply_filters( 'wenpai_plugin_display', $defaults, 'wpfonts' );
		if ( ! is_array( $filtered ) ) {
			return $defaults;
		}
		foreach ( array( 'brand', 'plugin_name', 'feedback_url', 'docs_url' ) as $key ) {
			if ( isset( $filtered[ $key ] ) && is_string( $filtered[ $key ] ) && '' !== trim( $filtered[ $key ] ) ) {
				$defaults[ $key ] = in_array( $key, array( 'brand', 'plugin_name' ), true )
					? sanitize_text_field( $filtered[ $key ] )
					: esc_url_raw( $filtered[ $key ] );
			}
		}
		if ( ! empty( $filtered['whitelabel'] ) || ! empty( $filtered['hide_links'] ) ) {
			$defaults['whitelabel'] = true;
			$defaults['hide_links'] = true;
		}
		if ( '文派字库' === $defaults['brand'] && ! $defaults['whitelabel'] ) {
			$defaults['brand'] = '';
		}
		if ( 'WPFonts' === $defaults['plugin_name'] && ( '' !== $defaults['brand'] || $defaults['whitelabel'] ) ) {
			$defaults['plugin_name'] = '';
		}
		if ( ! $defaults['whitelabel'] && '' === $defaults['brand'] ) {
			if ( 'WPFonts' === $defaults['plugin_name'] ) {
				$defaults['plugin_name'] = '';
			}
			if ( 'https://wpcy.com/document' === $defaults['docs_url'] ) {
				$defaults['docs_url'] = '';
			}
		}
		return $defaults;
	}

	/**
	 * Register the public option group.
	 *
	 * @return void
	 */
	public static function register_settings() {
		WPFonts_Settings::register();
		WPFonts_Schema::register();
	}

	/**
	 * Load the kit on this screen only. Handle stays wenpai-admin-ui.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		$expected = class_exists( 'Wenpai_Admin_Menu', false ) ? Wenpai_Admin_Menu::hook( 'wpfonts' ) : 'settings_page_wpfonts';
		if ( $hook !== $expected ) {
			return;
		}
		self::boot();
		if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
			Wenpai_Admin_Loader::enqueue(
				array(
					'full' => true,
					'body' => 'wpfonts-admin',
				)
			);
		}
		wp_enqueue_style(
			'wpfonts-admin',
			WPFONTS_DIR_URL . 'assets/css/wpfonts-admin.css',
			array( 'wenpai-admin-ui' ),
			WPFONTS_VERSION
		);
		wp_register_script(
			'wpfonts-admin-part-01',
			WPFONTS_DIR_URL . 'assets/js/wpfonts-admin-parts/01-utils-and-glyphs.js',
			array(),
			WPFONTS_VERSION,
			true
		);
		wp_register_script(
			'wpfonts-admin-part-02',
			WPFONTS_DIR_URL . 'assets/js/wpfonts-admin-parts/02-catalog-render.js',
			array( 'wpfonts-admin-part-01' ),
			WPFONTS_VERSION,
			true
		);
		wp_enqueue_script(
			'wpfonts-admin',
			WPFONTS_DIR_URL . 'assets/js/wpfonts-admin.js',
			array( 'wpfonts-admin-part-01', 'wpfonts-admin-part-02' ),
			WPFONTS_VERSION,
			true
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selector.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		if ( 'settings' === $tab ) {
			wp_enqueue_script(
				'wpfonts-line-probe',
				WPFONTS_DIR_URL . 'assets/js/wpfonts-admin-parts/03-line-probe.js',
				array( 'wpfonts-admin' ),
				WPFONTS_VERSION,
				true
			);
			wp_localize_script(
				'wpfonts-admin',
				'wpfontsCatalog',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'wpfonts_catalog' ),
				)
			);
			self::enqueue_catalog_glyphs();
		}
		if ( 'tools' === $tab ) {
			WPFonts_Packages::enqueue_admin_previews();
			if ( class_exists( 'WPFonts_Compliance_Scanner', false ) ) {
				WPFonts_Compliance_Scanner::enqueue_assets();
			}
		}
	}

	/**
	 * Register standardized WordPress Plugins list (`plugins.php`) action and row meta links.
	 *
	 * @return void
	 */
	public static function register_plugin_links() {
		self::boot();
		if ( ! defined( 'WPFONTS_FILE' ) || ! class_exists( 'Wenpai_Admin_Shell', false ) ) {
			return;
		}
		Wenpai_Admin_Shell::register_plugin_links(
			WPFONTS_FILE,
			array(
				'slug'         => 'wpfonts',
				'menu_slug'    => 'wpfonts',
				'homepage_url' => 'https://wpcy.com/fonts',
				'docs_url'     => 'https://wpcy.com/document',
			)
		);
	}

	/**
	 * Replace the core "Settings saved." line on this screen.
	 *
	 * @param string $translated Translated text.
	 * @param string $text       Original text.
	 * @param string $domain     Text domain.
	 * @return string
	 */
	public static function saved_label( $translated, $text, $domain ) {
		if ( 'default' !== $domain || 'Settings saved.' !== $text ) {
			return $translated;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
		if ( ! isset( $_GET['page'] ) || 'wpfonts' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return $translated;
		}
		return __( '已保存。', 'wpfonts' );
	}

	/**
	 * Check the key again from the tools screen.
	 *
	 * @return void
	 */
	public static function recheck() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_recheck' );
		WPFonts_Settings::recheck();
		wp_safe_redirect( self::page_url( array( 'tab' => 'tools' ) ) );
		exit;
	}

	/**
	 * Catalog search or a manual snapshot refresh. Not registered for logged-out users.
	 *
	 * Search reads the local snapshot. Only the refresh flag calls the directory.
	 *
	 * @return void
	 */
	public static function ajax_catalog() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => self::catalog_messages()['fail'],
				),
				403
			);
		}
		check_ajax_referer( 'wpfonts_catalog' );
		$refresh = isset( $_POST['refresh'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['refresh'] ) );
		if ( $refresh ) {
			self::send_refresh_result( WPFonts_Catalog::refresh( true ) );
		}
		$page   = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : 1;
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$result = WPFonts_Catalog::read( $page, $search );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => self::catalog_messages()['fail'],
					'fonts'   => array(),
				)
			);
		}
		wp_send_json_success(
			array(
				'fonts'     => self::annotate_catalog_fonts( $result['fonts'], WPFonts_Settings::get() ),
				'page'      => $result['page'],
				'pageTotal' => $result['pageTotal'],
				'total'     => $result['total'],
				'cached'    => true,
			)
		);
	}

	/**
	 * JSON for the settings button. A failed refresh still returns the old rows.
	 *
	 * @param array $result Refresh result.
	 * @return void
	 */
	private static function send_refresh_result( array $result ) {
		$messages = self::catalog_messages();
		$fonts    = ( isset( $result['fonts'] ) && is_array( $result['fonts'] ) ) ? $result['fonts'] : array();
		$fonts    = self::annotate_catalog_fonts( $fonts, WPFonts_Settings::get() );
		$fresh    = ! empty( $result['ok'] ) && empty( $result['stale'] ) && empty( $result['cooling'] );
		if ( $fresh ) {
			wp_send_json_success(
				array(
					'message'    => $messages['updated'],
					'fonts'      => $fonts,
					'updated_at' => isset( $result['updated_at'] ) ? (int) $result['updated_at'] : 0,
				)
			);
		}
		wp_send_json_error(
			array(
				'message' => array() === $fonts ? $messages['fail'] : $messages['stale'],
				'fonts'   => $fonts,
			)
		);
	}
}
