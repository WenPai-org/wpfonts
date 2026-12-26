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
			__( '管理字体包、接口检查、合规扫描与配置迁移。', 'wpfonts' )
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
		self::render_state_banner( $state, 'tools' );
		self::render_selection_summary( $settings );

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '健康检查', 'wpfonts' ), 'tip' => __( '由服务器向文风接口验证 API Key，页面上不会暴露明文密钥。', 'wpfonts' ), 'tile' => false ) );
		echo '<div class="field wenpai-field--row"><div class="field-label">' . esc_html__( '检测方式', 'wpfonts' ) . '</div><div class="field-ctl">';
		echo '<p class="hint">' . esc_html__( '由服务器直连验证授权状态，不经过前台字体加速线路。', 'wpfonts' ) . '</p>';
		echo '</div></div>';
		echo '<div class="field wenpai-field--row"><div class="field-label">' . esc_html__( '检查结果', 'wpfonts' ) . '</div><div class="field-ctl">';
		self::render_health_result( $settings['key_status'], $has_key );
		echo '</div></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpfonts_recheck' );
		echo '<input type="hidden" name="action" value="wpfonts_recheck">';
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'start'   => true,
				'meta'    => __( '随时可手动复检文风 API Key 与接口连通状态。', 'wpfonts' ),
				'actions' => array(
					array(
						'label'   => __( '重新检查', 'wpfonts' ),
						'variant' => 'secondary',
						'type'    => 'submit',
					),
				),
			)
		);
		echo '</form>';
		echo Wenpai_Admin_UI::card_close_html();

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '样式链接', 'wpfonts' ), 'tip' => __( '预览前台将加载的公开样式链接文本，本页不下载远程字体。', 'wpfonts' ), 'tile' => false ) );
		self::render_link_preview( $settings, $state, false );
		echo Wenpai_Admin_UI::card_close_html();

		self::render_compliance_scan_card();

		echo '</div>';
	}

	/**
	 * Quiet native card for one-click theme font compliance scanning.
	 *
	 * @return void
	 */
	private static function render_compliance_scan_card() {
		$display = method_exists( __CLASS__, 'suite_display' ) ? self::suite_display() : array();
		$wl_hide = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title' => __( '主题字体合规扫描', 'wpfonts' ),
				'tip'   => __( '扫描当前主题与已选文风字体，生成可留档的 Markdown 合规清单。', 'wpfonts' ),
				'tile'  => false,
			)
		);
		echo '<div id="wpfonts-compliance-scan" class="field wenpai-field--row" data-busy="' . esc_attr__( '正在扫描主题字体合规状态', 'wpfonts' ) . '" data-fail="' . esc_attr__( '暂时无法扫描主题字体合规状态，请稍后再试。', 'wpfonts' ) . '" data-copied="' . esc_attr__( '已复制 Markdown 清单', 'wpfonts' ) . '">';
		echo '<div class="field-label">' . esc_html__( '合规清单', 'wpfonts' ) . '</div>';
		echo '<div class="field-ctl">';
		echo '<div class="wpfonts-compliance-actions">';
		echo '<button type="button" class="btn btn-secondary" id="wpfonts-compliance-scan-btn">' . esc_html__( '合规扫描', 'wpfonts' ) . '</button>';
		echo '<button type="button" class="btn btn-secondary" id="wpfonts-compliance-copy-btn" hidden>' . esc_html__( '复制清单', 'wpfonts' ) . '</button>';
		echo '<button type="button" class="btn btn-secondary" id="wpfonts-compliance-download-btn" hidden>' . esc_html__( '下载清单', 'wpfonts' ) . '</button>';
		echo '</div>';
		echo '<p class="hint" id="wpfonts-compliance-status" hidden></p>';
		echo '<div class="wpfonts-compliance-result" id="wpfonts-compliance-result" hidden>';
		echo '<p class="hint" id="wpfonts-compliance-meta"></p>';
		echo '<textarea id="wpfonts-compliance-md" class="wpfonts-compliance-md" rows="10" readonly aria-label="' . esc_attr__( '主题字体合规清单 Markdown', 'wpfonts' ) . '"></textarea>';
		echo '</div>';
		if ( ! $wl_hide ) {
			$console_href = Wenpai_Admin_UI::outbound_url( WPFonts_Link::CONSOLE_URL, 'wpfonts', 'tools_compliance', $display );
			echo '<p class="hint">' . esc_html__( '离线或无法连接接口时会自动回退到本地目录核验；如需项目级商用字体托管与授权管理，可访问', 'wpfonts' ) . ' <a href="' . esc_url( $console_href ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '文风云控制台', 'wpfonts' ) . ' <span aria-hidden="true">↗</span></a>。</p>';
		} else {
			echo '<p class="hint">' . esc_html__( '离线或无法连接接口时会自动回退到本地目录核验。', 'wpfonts' ) . '</p>';
		}
		echo '</div></div>';
		echo Wenpai_Admin_UI::card_close_html();
	}
}
