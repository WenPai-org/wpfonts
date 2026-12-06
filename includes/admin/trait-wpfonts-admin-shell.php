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
			'version'            => __( '文派字库（WPFonts）', 'wpfonts' ) . ' · ' . WPFONTS_VERSION,
			'new_tab_label'      => __( '（在新标签页打开）', 'wpfonts' ),
			'doc_url'            => 'https://wpcy.com/fonts',
			'doc_label'          => __( '文档', 'wpfonts' ),
		);

		$display = self::suite_display();
		if ( '' !== $display['brand'] ) {
			$args['name']    = $display['brand'] . __( '字库', 'wpfonts' );
			$args['version'] = $display['brand'] . __( '字库（WPFonts）', 'wpfonts' ) . ' · ' . WPFONTS_VERSION;
		}
		if ( '' !== $display['feedback_url'] ) {
			$args['feedback_url'] = $display['feedback_url'];
		}
		if ( '' !== $display['docs_url'] ) {
			$args['doc_url'] = $display['docs_url'];
		}

		return $args;
	}

	/**
	 * Blue mark with a T, matching the prototype.
	 *
	 * @return string
	 */
	private static function mark_html() {
		return '<svg viewBox="0 0 16 16" aria-hidden="true"><text x="8" y="12" text-anchor="middle" font-size="11" font-family="sans-serif" font-weight="600" fill="currentColor">T</text></svg>';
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
		unset( $settings );
		Wenpai_Admin_Shell::page_head(
			__( '概览', 'wpfonts' ),
			__( '系统字体开箱即用；需要文风字体时，开启文风云或安装字体包。', 'wpfonts' )
		);
		echo '<div class="wenpai-stack">';
		self::render_state_banner( $state );
		echo '<section class="card">';
		echo '<h2 class="card-title">' . esc_html__( '运行状态', 'wpfonts' ) . '</h2>';
		self::status_row( 'ok', 'info', __( '系统字体', 'wpfonts' ), __( '使用设备自带字体，前台不加载远程字体。', 'wpfonts' ), 'ok', __( '可用', 'wpfonts' ) );
		self::status_row(
			self::cdn_tile( $state ),
			'cloud',
			__( '文风云® CDN', 'wpfonts' ),
			self::cdn_desc( $state ),
			self::cdn_pill( $state ),
			self::cdn_pill_label( $state )
		);
		$embed_ok = ( 'ok' === $state );
		self::status_row(
			$embed_ok ? 'ok' : '',
			'external',
			__( '样式链接', 'wpfonts' ),
			$embed_ok ? __( '前台会加载文风服务器上的样式链接。', 'wpfonts' ) : __( '前台不加载远程样式。', 'wpfonts' ),
			$embed_ok ? 'ok' : 'mute',
			$embed_ok ? __( '会加载', 'wpfonts' ) : __( '未加载', 'wpfonts' )
		);
		self::render_local_row();
		self::render_cjk_row();
		echo '</section>';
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
			__( '系统字体无需配置。文风云默认关闭，开启并保存后生效。', 'wpfonts' ),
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

		echo '<form method="post" action="options.php">';
		settings_fields( 'wpfonts' );
		echo '<input type="hidden" name="wpfonts_settings[surface]" value="' . esc_attr( $mode ) . '">';
		echo '<section class="card">';

		self::render_system_fonts( $settings );
		self::render_cjk_fields( $settings );

		ob_start();
		self::cdn_switch( ! empty( $settings['cdn_enabled'] ) );
		$wpfonts_cdn_control = (string) ob_get_clean();
		echo Wenpai_Admin_UI::row_html(
			array(
				'icon'         => 'cloud',
				'state'        => 'accent',
				'title'        => __( '开启文风云', 'wpfonts' ),
				'title_id'     => 'wpfonts-cdn-t',
				'desc'         => __( '默认关闭。开启并保存后，前台加载文风样式；关闭时只使用系统字体。', 'wpfonts' ),
				'desc_id'      => 'wpfonts-cdn-d',
				'control_html' => $wpfonts_cdn_control,
			)
		);

		self::render_key_field( $has_key, $state );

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

		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'actions' => array(
					array(
						'label'   => __( '保存设置', 'wpfonts' ),
						'variant' => 'primary',
						'type'    => 'submit',
					),
				),
			)
		);
		echo '</section>';
		echo '</form>';
		self::render_breaker_reset_form( $mode );

		echo '</div>';
	}
}
