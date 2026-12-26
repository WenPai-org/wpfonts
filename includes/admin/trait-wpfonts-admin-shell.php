<?php
/**
 * WPFonts Admin shell rendering, overview, and settings tabs.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Shell_Trait {

	/**
	 * Render the current screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限打开这一页。', 'wpfonts' ) );
		}
		self::boot();
		if ( ! class_exists( 'Wenpai_Admin_Shell', false ) ) {
			wp_die( esc_html__( '这一页暂时打不开。请重新安装插件后再试。', 'wpfonts' ) );
		}

		$tab     = self::query_key( 'tab', 'overview' );
		$section = self::query_key( 'section', '' );
		$mode    = self::query_key( 'mode', 'simple' );
		if ( 'packages' === $tab ) {
			$tab     = 'tools';
			$section = 'packages';
		}
		if ( ! in_array( $tab, array( 'overview', 'settings', 'tools', 'help' ), true ) ) {
			$tab = 'overview';
		}
		if ( ! in_array( $section, array( 'packages', 'migration' ), true ) ) {
			$section = '';
		}
		if ( 'advanced' !== $mode ) {
			$mode = 'simple';
		}

		$settings = WPFonts_Settings::get();
		$has_key  = WPFonts_Settings::has_key();
		$state    = WPFonts_Settings::view_state( $settings, $has_key );
		$args     = self::shell_args( $tab );

		Wenpai_Admin_Shell::open( $args );
		if ( 'settings' === $tab ) {
			self::render_settings( $settings, $state, $has_key, $mode );
		} elseif ( 'tools' === $tab ) {
			self::render_tools( $settings, $state, $has_key, $section );
		} elseif ( 'help' === $tab ) {
			self::render_help();
		} else {
			self::render_overview( $settings, $state );
		}
		Wenpai_Admin_Shell::close( $args );
	}

	/**
	 * Boot the kit if the main file registered it.
	 *
	 * @return void
	 */
	private static function boot() {
		if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
			wenpai_admin_ui_boot();
		}
	}

	/**
	 * Read a view query arg.
	 *
	 * @param string $key      Query key.
	 * @param string $fallback Default value.
	 * @return string
	 */
	private static function query_key( $key, $fallback ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selector, not a form action.
		if ( ! isset( $_GET[ $key ] ) ) {
			return $fallback;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same read-only selector.
		return sanitize_key( wp_unslash( $_GET[ $key ] ) );
	}

	/**
	 * Admin URL for this plugin.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
			return Wenpai_Admin_Menu::url( 'wpfonts', $args );
		}
		$args = array_merge( array( 'page' => 'wpfonts' ), $args );
		return add_query_arg( $args, admin_url( 'options-general.php' ) );
	}

	/**
	 * Shell arguments shared by open and close.
	 *
	 * @param string $tab Current tab id.
	 * @return array
	 */
	private static function shell_args( $tab ) {
		$icon = static function ( $name ) {
			return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
		};
		$args = array(
			'slug'               => 'wpfonts',
			'name'               => __( '文派字库', 'wpfonts' ),
			'mark_html'          => self::mark_html(),
			'row_icon_style'     => 'bare',
			'current'            => $tab,
			'tabs'               => array(
				array(
					'id'        => 'overview',
					'label'     => __( '概览', 'wpfonts' ),
					'url'       => self::page_url(),
					'icon_html' => $icon( 'overview' ),
				),
				array(
					'id'        => 'settings',
					'label'     => __( '设置', 'wpfonts' ),
					'url'       => self::page_url( array( 'tab' => 'settings' ) ),
					'icon_html' => $icon( 'settings' ),
				),
				array(
					'id'        => 'tools',
					'label'     => __( '工具', 'wpfonts' ),
					'url'       => self::page_url( array( 'tab' => 'tools' ) ),
					'icon_html' => $icon( 'tools' ),
				),
			),
			'help_url'           => self::page_url( array( 'tab' => 'help' ) ),
			'help_label'         => __( '帮助', 'wpfonts' ),
			'help_icon_html'     => $icon( 'help' ),
			'feedback_url'       => 'https://wpcy.com/support',
			'feedback_label'     => __( '反馈', 'wpfonts' ),
			'feedback_icon_html' => $icon( 'feedback' ),
			'version'            => 'WPFonts ' . WPFONTS_VERSION,
			'new_tab_label'      => __( '（在新标签页打开）', 'wpfonts' ),
			'doc_url'            => 'https://wpcy.com/fonts',
			'doc_label'          => __( '使用文档', 'wpfonts' ),
		);

		return self::apply_suite_display( $args );
	}

	/**
	 * Blue mark with a T, matching the prototype.
	 *
	 * @return string
	 */
	private static function mark_html() {
		return '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3.5 3.5h9v1.75H8.88v7.25H7.12V5.25H3.5V3.5Z" fill="currentColor"/></svg>';
	}

	/**
	 * Echo a kit icon.
	 *
	 * @param string $name Icon name.
	 * @return void
	 */
	private static function icon( $name ) {
		if ( ! class_exists( 'Wenpai_Admin_Icons', false ) ) {
			return;
		}
		echo Wenpai_Admin_Icons::svg( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Wenpai_Admin_Icons::svg().
	}

	/**
	 * Hide the following block while CDN is off. Kit JS applies it.
	 *
	 * @return void
	 */
	private static function cdn_depends() {
		echo ' data-wenpai-depends-on="' . esc_attr( 'wpfonts_settings[cdn_enabled]' ) . '" data-wenpai-depends-value="1"';
	}

	/**
	 * field_html() for a schema-declared field.
	 *
	 * @param string $id Schema field id.
	 * @return string
	 */
	private static function schema_field_html( $id ) {
		$fw = WPFonts_Schema::framework();
		if ( null === $fw ) {
			return '';
		}
		return (string) $fw->field_html( $id );
	}

	/**
	 * Overview.
	 *
	 * @param array  $settings Public settings.
	 * @param string $state    View state.
	 * @return void
	 */
	private static function render_overview( array $settings, $state ) {
		Wenpai_Admin_Shell::page_head( __( '概览', 'wpfonts' ), __( '查看系统字体、Google Fonts 加速与文风字体状态。', 'wpfonts' ) );
		echo '<div class="wenpai-stack">';
		self::render_state_banner( $state, 'overview' );
		echo '<section class="card" id="wpfonts-overview-status"><h2 class="card-title">' . esc_html__( '运行状态', 'wpfonts' ) . '</h2>';
		self::status_row( 'ok', 'info', __( '系统字体', 'wpfonts' ), __( '使用设备自带字体，前台零远程加载', 'wpfonts' ), 'ok', __( '可用', 'wpfonts' ), __( '系统字体开箱即用，可在「设置」页按语种筛选字体库显示。', 'wpfonts' ) );
		self::render_google_fonts_overview_row( $settings );
		self::status_row( self::cdn_tile( $state ), 'cloud', __( '文风云® CDN', 'wpfonts' ), self::cdn_desc( $state ), self::cdn_pill( $state ), self::cdn_pill_label( $state ), __( '开启后前台加载 cn.windfonts.com 动态分片样式，网页中不暴露 API Key。', 'wpfonts' ) );
		if ( 'empty' !== $state ) {
			$embed_ok = ( 'ok' === $state );
			self::status_row( $embed_ok ? 'ok' : '', 'external', __( '样式链接', 'wpfonts' ), $embed_ok ? __( '前台已加载文风云远程样式', 'wpfonts' ) : __( '当前未加载远程样式', 'wpfonts' ), $embed_ok ? 'ok' : 'mute', $embed_ok ? __( '会加载', 'wpfonts' ) : __( '未加载', 'wpfonts' ) );
		}
		self::render_local_row();
		$cjk_state = class_exists( 'WPFonts_CJK', false ) ? WPFonts_CJK::overview() : array( 'on' => false );
		if ( ! empty( $cjk_state['on'] ) || 'empty' !== $state || 'active' === WPFonts_Packages::presence() ) {
			self::render_cjk_row();
		}
		echo '</section>';
		self::render_wpcy_overview_gate();
		echo '</div>';
	}

	/**
	 * Settings, simple or advanced.
	 *
	 * @param array  $settings Public settings.
	 * @param string $state    View state.
	 * @param bool   $has_key  Whether a key is stored.
	 * @param string $mode     simple|advanced.
	 * @return void
	 */
	private static function render_settings( array $settings, $state, $has_key, $mode ) {
		$simple   = self::page_url( array( 'tab' => 'settings', 'mode' => 'simple' ) );
		$advanced = self::page_url( array( 'tab' => 'settings', 'mode' => 'advanced' ) );
		$aside    = '<nav class="seg wenpai-subnav" aria-label="' . esc_attr__( '简单或高级', 'wpfonts' ) . '">';
		$aside   .= '<a class="' . esc_attr( 'simple' === $mode ? 'on' : '' ) . '" href="' . esc_url( $simple ) . '">' . esc_html__( '简单', 'wpfonts' ) . '</a>';
		$aside   .= '<a class="' . esc_attr( 'advanced' === $mode ? 'on' : '' ) . '" href="' . esc_url( $advanced ) . '">' . esc_html__( '高级', 'wpfonts' ) . '</a>';
		$aside   .= '</nav>';

		Wenpai_Admin_Shell::page_head(
			__( '设置', 'wpfonts' ),
			__( '配置 Google Fonts 加速、文风云 CDN 与系统字体。', 'wpfonts' ),
			$aside
		);

		echo '<div class="wenpai-stack">';
		$note = WPFonts_Settings::pull_note();
		if ( 'rejected' === $note ) {
			self::notice( 'bad', __( '刚才填写的 Key 没有保存。请到文风重新复制 Key。', 'wpfonts' ) );
		} elseif ( 'subset_rejected' === $note ) {
			self::notice( 'bad', __( '刚才填写的子集签发密钥格式有误，没有保存。请核对后再试。', 'wpfonts' ) );
		} elseif ( 'custom_host_rejected' === $note ) {
			self::notice( 'bad', __( '自定义域名格式无效，请填写不含路径、端口与内网后缀的公网域名。', 'wpfonts' ) );
		}
		if ( 'reset' === self::query_key( 'wpfonts_breaker', '' ) ) {
			self::notice( 'ok', __( '已恢复子集服务连接尝试。', 'wpfonts' ) );
		}
		self::render_state_banner( $state, 'settings' );
		if ( class_exists( 'WPFonts_Multisite_UI', false ) ) {
			WPFonts_Multisite_UI::render_scope_banner();
		}

		echo '<form method="post" action="options.php" class="wenpai-stack">';
		settings_fields( 'wpfonts' );
		echo '<input type="hidden" name="wpfonts_settings[surface]" value="' . esc_attr( $mode ) . '">';

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( 'Google Fonts 国内加速', 'wpfonts' ), 'tip' => __( '自动替换主题与插件中的 Google Fonts 链接为国内镜像节点，无需修改主题代码。', 'wpfonts' ), 'icon' => 'flash' ) );
		self::render_google_fonts_fields( $settings, $mode );
		echo Wenpai_Admin_UI::card_close_html();

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '文风云 CDN', 'wpfonts' ), 'tip' => __( '开启并保存后，前台加载 cn.windfonts.com 动态分片样式；关闭时仅使用系统字体。', 'wpfonts' ), 'icon' => 'cloud' ) );
		$cdn_on = ! empty( $settings['cdn_enabled'] );
		echo '<div class="field wenpai-field--row wenpai-field--center">';
		echo '<div class="field-label" id="wpfonts-cdn-t"><span>' . esc_html__( '开启文风云', 'wpfonts' ) . '</span>'
			. ( class_exists( 'WPFonts_Multisite_UI', false ) ? WPFonts_Multisite_UI::provenance_badge_html( 'cdn_enabled' ) : '' )
			. Wenpai_Admin_UI::tip_html( __( '默认关闭。开启并保存后，前台加载文风样式；关闭时只使用系统字体。', 'wpfonts' ) )
			. '</div><div class="field-ctl">';
		self::cdn_switch( $cdn_on );
		echo '</div></div>';

		self::render_key_field( $has_key, $state, $cdn_on );
		if ( 'advanced' === $mode ) {
			self::render_region_field( $settings );
			echo '<div id="wpfonts-font-pick">';
			self::render_locale_suggestion( $settings );
			self::render_catalog_field( $settings );
			self::render_family_field( $settings );
			echo '</div>';
			self::render_subset_field( $settings );
			self::render_v2_accel_fields( $settings );
			self::render_project_field( $settings );
		} else {
			echo '<div id="wpfonts-font-pick">';
			self::render_locale_suggestion( $settings );
			self::render_family_field( $settings );
			echo '</div>';
		}
		self::render_link_field( $settings, $state );
		echo Wenpai_Admin_UI::card_close_html();

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '系统字体与中文回退', 'wpfonts' ), 'tip' => __( '管理系统字体库显示及正文、标题与中文回退字族。', 'wpfonts' ), 'icon' => 'info' ) );
		self::render_system_fonts( $settings );
		self::render_cjk_fields( $settings );
		echo Wenpai_Admin_UI::card_foot_html( array( 'start' => true, 'meta' => __( '保存上方全部字体与加速配置。', 'wpfonts' ), 'actions' => array( array( 'label' => __( '保存设置', 'wpfonts' ), 'variant' => 'primary', 'type' => 'submit' ) ) ) );
		echo Wenpai_Admin_UI::card_close_html();
		echo '</form>';
		self::render_breaker_reset_form( $mode );

		echo '</div>';
	}
}
