<?php
/**
 * WPFonts Admin tools screen renderer (`工具` tab).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Tools_Trait {

	/**
	 * Tools: health check, packages, and migration sections.
	 *
	 * @param array  $settings Public settings.
	 * @param string $state    View state.
	 * @param bool   $has_key  Whether a key is stored.
	 * @param string $section  Optional sub-section (`packages` or `migration`).
	 * @return void
	 */
	private static function render_tools( array $settings, $state, $has_key, $section = '' ) {
		Wenpai_Admin_Shell::page_head(
			__( '工具', 'wpfonts' ),
			__( '安装字体包、检查文风 API Key、预览样式链接，并导出或导入字体记录（不含密钥）。', 'wpfonts' )
		);
		echo '<div class="wenpai-stack">';
		echo Wenpai_Admin_UI::subnav_html(
			array(
				'label'   => __( '工具分区', 'wpfonts' ),
				'current' => '' !== $section ? $section : 'tools',
				'slug'    => 'wpfonts',
				'query'   => array( 'tab' => 'tools' ),
				'items'   => array(
					array(
						'id'    => 'tools',
						'label' => __( '日常', 'wpfonts' ),
					),
					array(
						'id'    => 'packages',
						'label' => __( '字体包', 'wpfonts' ),
					),
					array(
						'id'    => 'migration',
						'label' => __( '迁移', 'wpfonts' ),
					),
				),
			)
		);
		if ( 'packages' === $section ) {
			self::render_packages_body();
			echo '</div>';
			return;
		}
		if ( 'migration' === $section ) {
			self::render_migration( $settings );
			echo '</div>';
			return;
		}
		self::render_state_banner( $state );
		self::render_selection_summary( $settings );

		if ( ! empty( $settings['cdn_enabled'] ) && class_exists( 'WPFonts_Usage', false ) ) {
			echo Wenpai_Admin_UI::status_list_html(
				array(
					'items' => array(
						array(
							'label' => __( '本月用量', 'wpfonts' ),
							'value' => WPFonts_Usage::summary_text(),
						),
					),
				)
			);
		}

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '健康检查', 'wpfonts' ), 'sub' => __( '在服务器上向文风验证。页面上不会显示 Key。', 'wpfonts' ), 'icon' => 'info', 'state' => 'warn' ) );
		echo '<div class="field"><div class="field-label">' . esc_html__( '请求', 'wpfonts' ) . '</div><div class="field-ctl">';
		echo Wenpai_Admin_UI::code_inline_html( array( 'code' => 'GET /api/key/status', 'copy' => false ) );
		echo '<p class="hint">' . esc_html__( '验证请求发往 app.windfonts.com，不走字体 CDN。', 'wpfonts' ) . '</p>';
		echo '</div></div>';
		echo '<div class="field"><div class="field-label">' . esc_html__( '结果', 'wpfonts' ) . '</div><div class="field-ctl">';
		self::render_health_result( $settings['key_status'], $has_key );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpfonts_recheck' );
		echo '<input type="hidden" name="action" value="wpfonts_recheck">';
		echo '<p><button type="submit" class="btn btn-secondary">' . esc_html__( '再检查一次', 'wpfonts' ) . '</button></p>';
		echo '</form>';
		echo '</div></div>';
		echo '</section>';

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '样式链接', 'wpfonts' ), 'sub' => __( '这里显示前台将加载的样式地址。', 'wpfonts' ), 'icon' => 'external' ) );
		self::render_link_preview( $settings, $state, false );
		echo '</section>';

		echo '</div>';
	}
}
