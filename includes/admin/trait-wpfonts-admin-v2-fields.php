<?php
/**
 * WPFonts Admin v2 dual-end controls: locale tip, conditional load, precision subset, and breaker reset.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_V2_Fields_Trait {

	/**
	 * Lightweight single-line suggestion when a `zh_CN` site picked `wenfeng-syhtcjk`.
	 *
	 * Never shown on `zh_TW`, `zh_HK`, `ja`, or non-Simplified locales, and never
	 * mutates stored settings unless the user explicitly submits `switch_syhtcn=1`.
	 *
	 * @param array  $settings Public settings.
	 * @param string $locale   Optional locale override.
	 * @return void
	 */
	private static function render_locale_suggestion( array $settings, $locale = '' ) {
		if ( ! class_exists( 'WPFonts_CJK', false ) || ! method_exists( 'WPFonts_CJK', 'should_suggest_syhtcn' ) ) {
			return;
		}
		if ( ! WPFonts_CJK::should_suggest_syhtcn( $settings, $locale ) ) {
			return;
		}
		echo '<div class="wpfonts-locale-tip" id="wpfonts-locale-tip" role="status">';
		echo '<span class="wpfonts-locale-tip__text">' . esc_html__( '当前站点为简体中文，切换为思源黑体 CN（wenfeng-syhtcn）可减少约 60% 字体流量', 'wpfonts' ) . '</span>';
		echo '<span class="wpfonts-locale-tip__actions">';
		echo '<button type="submit" class="btn btn-secondary btn-sm" name="wpfonts_settings[switch_syhtcn]" value="1">' . esc_html__( '改用思源黑体 CN', 'wpfonts' ) . '</button>';
		echo '<button type="button" class="btn btn-ghost btn-sm" data-wpfonts-dismiss-tip>' . esc_html__( '忽略', 'wpfonts' ) . '</button>';
		echo '</span></div>';
	}

	/**
	 * Advanced-only acceleration toggles (`conditional_load` and `precision_subset`).
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_v2_accel_fields( array $settings ) {
		echo '<div class="field" id="wpfonts-conditional-load-field"';
		self::cdn_depends();
		echo '>';
		echo '<div class="field-label" id="wpfonts-conditional-load-t">' . esc_html__( '按页面按需加载', 'wpfonts' ) . '</div>';
		echo '<div class="field-ctl">';
		self::toggle_switch(
			'wpfonts-conditional-load',
			'wpfonts_settings[conditional_load]',
			! empty( $settings['conditional_load'] ),
			'wpfonts-conditional-load-t',
			'wpfonts-conditional-load-d'
		);
		echo '<p class="hint" id="wpfonts-conditional-load-d">' . esc_html__( '仅在页面实际用到对应字族时输出样式表。', 'wpfonts' ) . '</p>';
		echo '</div></div>';

		echo '<div class="field" id="wpfonts-precision-subset-field"';
		self::cdn_depends();
		echo '>';
		echo '<div class="field-label" id="wpfonts-precision-subset-t">' . esc_html__( '标题与导航精准子集', 'wpfonts' ) . '</div>';
		echo '<div class="field-ctl">';
		self::toggle_switch(
			'wpfonts-precision-subset',
			'wpfonts_settings[precision_subset]',
			! empty( $settings['precision_subset'] ),
			'wpfonts-precision-subset-t',
			'wpfonts-precision-subset-d'
		);
		echo '<p class="hint" id="wpfonts-precision-subset-d">' . esc_html__( '仅对 300 字以内的标题、导航与艺术字启用按需裁剪，超限或异常时自动回退标准静态分片，正文不受影响。', 'wpfonts' ) . '</p>';

		if ( self::is_subset_breaker_open() ) {
			echo '<div class="wpfonts-breaker-tip" id="wpfonts-breaker-tip" role="status">';
			echo '<span class="wpfonts-breaker-tip__text">' . esc_html__( '子集服务暂时繁忙，当前已自动回退标准静态分片，前台显示不受影响。', 'wpfonts' ) . '</span>';
			echo '<button type="submit" class="btn btn-secondary btn-sm" form="wpfonts-reset-breaker-form" name="wpfonts_settings[reset_subset_breaker]" value="1">' . esc_html__( '恢复尝试', 'wpfonts' ) . '</button>';
			echo '</div>';
		}

		self::render_subset_secret_block( $settings );
		echo '</div></div>';
	}

	/**
	 * Masked HMAC secret field shown only when `precision_subset` is enabled.
	 *
	 * Plaintext secret is never echoed in HTML attributes or page text.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_subset_secret_block( array $settings ) {
		$subset_on  = ! empty( $settings['precision_subset'] );
		$has_secret = class_exists( 'WPFonts_Settings', false ) && WPFonts_Settings::has_subset_secret();
		$stored_opt = class_exists( 'WPFonts_Settings', false ) && '' !== (string) get_option( WPFonts_Settings::SUBSET_SECRET_OPTION, '' );

		echo '<div class="wpfonts-subset-secret" id="wpfonts-subset-secret-wrap" data-wenpai-depends-on="wpfonts_settings[precision_subset]" data-wenpai-depends-value="1"';
		if ( ! $subset_on ) {
			echo ' hidden inert data-wenpai-dep-hidden';
		}
		echo '>';
		echo '<label class="field-label" for="wpfonts-subset-secret">' . esc_html__( '子集签发密钥', 'wpfonts' ) . '</label>';
		$placeholder = $has_secret ? __( '已配置，留空保持不变', 'wpfonts' ) : __( '粘贴子集签发密钥', 'wpfonts' );
		echo '<input type="password" id="wpfonts-subset-secret" name="wpfonts_settings[subset_secret]" value="" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( $placeholder ) . '">';
		if ( $has_secret ) {
			echo '<p class="hint is-ok">' . esc_html__( '已配置，留空保持不变。', 'wpfonts' ) . '</p>';
			if ( $stored_opt ) {
				echo '<label class="wenpai-field__clear"><input type="checkbox" name="wpfonts_settings[clear_subset_secret]" value="1"> ' . esc_html__( '清除已保存的密钥', 'wpfonts' ) . '</label>';
			}
		} else {
			echo '<p class="hint">' . esc_html__( '在文风控制台获取。未配置密钥时自动使用标准静态分片。', 'wpfonts' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Standalone form target for the breaker reset button (avoids nested `<form>`).
	 *
	 * @param string $mode Current settings mode.
	 * @return void
	 */
	private static function render_breaker_reset_form( $mode ) {
		if ( 'advanced' !== $mode || ! self::is_subset_breaker_open() ) {
			return;
		}
		echo '<form id="wpfonts-reset-breaker-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden>';
		wp_nonce_field( 'wpfonts_reset_breaker' );
		echo '<input type="hidden" name="action" value="wpfonts_reset_breaker">';
		echo '</form>';
	}

	/**
	 * Render a kit switch control with native checkbox fallback.
	 *
	 * @param string $id          Input id.
	 * @param string $name        Input name.
	 * @param bool   $on          Checked state.
	 * @param string $labelledby  Label element id.
	 * @param string $describedby Description element id.
	 * @return void
	 */
	private static function toggle_switch( $id, $name, $on, $labelledby, $describedby ) {
		if ( class_exists( 'Wenpai_Admin_Settings', false ) ) {
			$html = Wenpai_Admin_Settings::switch_html(
				array(
					'id'          => $id,
					'name'        => $name,
					'checked'     => (bool) $on,
					'on'          => __( '已开启', 'wpfonts' ),
					'off'         => __( '未开启', 'wpfonts' ),
					'labelledby'  => $labelledby,
					'describedby' => $describedby,
				)
			);
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Wenpai_Admin_Settings::switch_html().
			return;
		}
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $on, true, false ) . '>';
	}

	/**
	 * Whether the precision-subset circuit breaker is currently open.
	 *
	 * @return bool
	 */
	private static function is_subset_breaker_open() {
		return class_exists( 'WPFonts_Precision_Subset', false ) && WPFonts_Precision_Subset::is_breaker_open();
	}

	/**
	 * Clear the precision-subset circuit breaker from the settings screen.
	 *
	 * @return void
	 */
	public static function reset_breaker() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_reset_breaker' );
		if ( class_exists( 'WPFonts_Precision_Subset', false ) ) {
			WPFonts_Precision_Subset::reset_breaker();
		}
		wp_safe_redirect(
			self::page_url(
				array(
					'tab'             => 'settings',
					'mode'            => 'advanced',
					'wpfonts_breaker' => 'reset',
				)
			)
		);
		exit;
	}
}
