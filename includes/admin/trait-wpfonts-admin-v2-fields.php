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
	 * Overview status row for Google Fonts domestic mirror acceleration.
	 *
	 * @since 1.3.0
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_google_fonts_overview_row( array $settings ) {
		$has_gf  = class_exists( 'WPFonts_Google_Fonts', false );
		$offline = $has_gf ? WPFonts_Google_Fonts::is_offline() : ( defined( 'WENPAI_OFFLINE_MODE' ) && WENPAI_OFFLINE_MODE );
		$enabled = $has_gf ? WPFonts_Google_Fonts::is_enabled( $settings ) : ( ! $offline && ! empty( $settings['google_fonts_accel'] ) );
		$tip     = __( '自动将主题与插件中的 Google Fonts 链接替换为国内加速镜像，无需修改主题代码。', 'wpfonts' );
		if ( $offline ) {
			self::status_row( 'warn', 'flash', __( 'Google Fonts 加速', 'wpfonts' ), __( '离线模式已暂停', 'wpfonts' ), 'warn', __( '已暂停', 'wpfonts' ), $tip );
			return;
		}
		if ( ! $enabled ) {
			self::status_row( '', 'flash', __( 'Google Fonts 加速', 'wpfonts' ), '', 'mute', __( '未开启', 'wpfonts' ), $tip );
			return;
		}
		$sc_lbl = $has_gf ? WPFonts_Google_Fonts::scope_label( isset( $settings['google_fonts_scope'] ) ? $settings['google_fonts_scope'] : 'both' ) : __( '前后台均加速', 'wpfonts' );
		self::status_row( 'ok', 'flash', __( 'Google Fonts 加速', 'wpfonts' ), $sc_lbl, 'ok', __( '已开启', 'wpfonts' ), $tip );
	}

	/**
	 * Progressive Google Fonts mirror acceleration fields inside the Settings card.
	 *
	 * @since 1.3.0
	 *
	 * @param array  $settings Public settings.
	 * @param string $mode     simple|advanced.
	 * @return void
	 */
	private static function render_google_fonts_fields( array $settings, $mode ) {
		$on = ! array_key_exists( 'google_fonts_accel', $settings ) || ! empty( $settings['google_fonts_accel'] );
		echo '<div class="field wenpai-field--row wenpai-field--center">';
		echo '<div class="field-label" id="wpfonts-gf-accel-t"><span>' . esc_html__( '国内加速', 'wpfonts' ) . '</span>'
			. Wenpai_Admin_UI::tip_html( __( '默认开启。自动替换主题与插件中的 Google Fonts 链接为国内镜像节点。', 'wpfonts' ) )
			. '</div><div class="field-ctl">';
		self::toggle_switch( 'wpfonts-gf-accel', 'wpfonts_settings[google_fonts_accel]', $on, 'wpfonts-gf-accel-t', '' );
		echo '</div></div>';
		self::render_gf_schema_or_select( 'google_fonts_mirror', __( '加速镜像节点', 'wpfonts' ), $settings );
		if ( 'advanced' === $mode ) {
			self::render_gf_schema_or_select( 'google_fonts_scope', __( '生效范围', 'wpfonts' ), $settings );
		}
	}

	/**
	 * Render a Google Fonts dependent select field via kit schema or fallback markup.
	 *
	 * @since 1.3.0
	 *
	 * @param string $id       Schema field id.
	 * @param string $label    Field label.
	 * @param array  $settings Public settings.
	 * @return void
	 */
	private static function render_gf_schema_or_select( $id, $label, array $settings ) {
		$html = self::schema_field_html( $id );
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Wenpai_Admin_Settings::field_html().
			return;
		}
		$has_gf  = class_exists( 'WPFonts_Google_Fonts', false );
		$choices = ( 'google_fonts_mirror' === $id )
			? ( $has_gf ? WPFonts_Google_Fonts::mirror_choices() : array( 'admincdn' => __( 'adminCDN 国内加速', 'wpfonts' ) ) )
			: ( $has_gf ? WPFonts_Google_Fonts::scope_choices() : array( 'both' => __( '前后台均加速', 'wpfonts' ) ) );
		$current = isset( $settings[ $id ] ) ? (string) $settings[ $id ] : '';
		echo '<div class="field wenpai-field--row" data-wenpai-depends-on="wpfonts_settings[google_fonts_accel]" data-wenpai-depends-value="1"><label class="field-label" for="wpfonts-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><div class="field-ctl"><select id="wpfonts-' . esc_attr( $id ) . '" name="wpfonts_settings[' . esc_attr( $id ) . ']">';
		foreach ( $choices as $val => $text ) {
			echo '<option value="' . esc_attr( $val ) . '"' . selected( $current, $val, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></div></div>';
	}

	/**
	 * Lightweight browser-side latency probe toolbar rendered inside the `region` field.
	 *
	 * Only probes enabled built-in WindFonts CDN lines; never touches `custom_cdn_host`.
	 *
	 * @return string
	 */
	private static function line_probe_html() {
		$lines = class_exists( 'WPFonts_Link', false ) ? WPFonts_Link::probe_lines() : array();
		$json  = function_exists( 'wp_json_encode' ) ? wp_json_encode( $lines ) : json_encode( $lines ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fallback in bare CLI tests.
		if ( ! is_string( $json ) ) {
			$json = '[]';
		}
		/* translators: %s: fastest CDN region label and latency summary. */
		$fastest_tpl = esc_attr__( '最快：%s', 'wpfonts' );
		/* translators: %s: fastest CDN region label. */
		$apply_tpl = esc_attr__( '选用最快线路（%s）', 'wpfonts' );
		/* translators: %s: selected CDN region label. */
		$applied_tpl = esc_attr__( '已选中 %s，点击底部「保存设置」后生效。', 'wpfonts' );

		return '<div class="wpfonts-line-probe" id="wpfonts-line-probe"'
			. ' data-lines="' . esc_attr( $json ) . '"'
			. ' data-busy="' . esc_attr__( '正在测试线路延迟', 'wpfonts' ) . '"'
			. ' data-fail="' . esc_attr__( '暂时无法完成线路测速，请稍后再试。', 'wpfonts' ) . '"'
			. ' data-fastest="' . $fastest_tpl . '"'
			. ' data-apply-tpl="' . $apply_tpl . '"'
			. ' data-applied="' . $applied_tpl . '">'
			. '<div class="wpfonts-line-probe__actions">'
			. '<button type="button" class="btn btn-secondary btn-sm" id="wpfonts-line-probe-btn">' . esc_html__( '线路测速', 'wpfonts' ) . '</button>'
			. '<button type="button" class="btn btn-ghost btn-sm" id="wpfonts-line-probe-apply" hidden>' . esc_html__( '选用最快线路', 'wpfonts' ) . '</button>'
			. '</div>'
			. '<p class="hint wpfonts-line-probe__status" id="wpfonts-line-probe-status" role="status" aria-live="polite" hidden></p>'
			. '</div>';
	}

	/**
	 * Optional enterprise custom CNAME field (`custom_cdn_host`, advanced mode only).
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_custom_cdn_field( array $settings ) {
		$html = self::schema_field_html( 'custom_cdn_host' );
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Wenpai_Admin_Settings::field_html().
			return;
		}
		$val = isset( $settings['custom_cdn_host'] ) ? (string) $settings['custom_cdn_host'] : '';
		echo '<div class="field wenpai-field--row" id="wpfonts-custom-cdn-field"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '>';
		echo '<label class="field-label" for="wpfonts-custom-cdn-host">' . esc_html__( '企业自定义域名', 'wpfonts' ) . '</label>';
		echo '<div class="field-ctl">';
		echo '<input type="text" id="wpfonts-custom-cdn-host" name="wpfonts_settings[custom_cdn_host]" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr__( '输入已绑定的 HTTPS 域名', 'wpfonts' ) . '" autocomplete="off" spellcheck="false">';
		echo '<p class="hint">' . esc_html__( '选填。仅支持已在文风控制台绑定并解析的纯 HTTPS 域名（不含路径或端口），留空则使用上方区域线路。', 'wpfonts' ) . '</p>';
		echo '</div></div>';
	}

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
		echo '<div class="wpfonts-locale-tip" id="wpfonts-locale-tip" role="status"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '>';
		echo '<span class="wpfonts-locale-tip__text">' . esc_html__( '当前站点为简体中文，切换为思源黑体 CN 可减少约 60% 字体流量', 'wpfonts' ) . '</span>';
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
		echo '<div class="field wenpai-field--row wenpai-field--center" id="wpfonts-conditional-load-field"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '><div class="field-label" id="wpfonts-conditional-load-t"><span>' . esc_html__( '按页面按需加载', 'wpfonts' ) . '</span>'
			. Wenpai_Admin_UI::tip_html( __( '仅在页面实际用到对应字族时输出样式表。', 'wpfonts' ) )
			. '</div><div class="field-ctl">';
		self::toggle_switch( 'wpfonts-conditional-load', 'wpfonts_settings[conditional_load]', ! empty( $settings['conditional_load'] ), 'wpfonts-conditional-load-t', '' );
		echo '</div></div>';

		echo '<div class="field wenpai-field--row" id="wpfonts-precision-subset-field"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '><div class="field-label" id="wpfonts-precision-subset-t"><span>' . esc_html__( '标题与导航精准子集', 'wpfonts' ) . '</span>'
			. Wenpai_Admin_UI::tip_html( __( '仅对 300 字以内的标题、导航与艺术字启用按需裁剪，超限或异常时自动回退标准静态分片，正文不受影响。', 'wpfonts' ) )
			. '</div><div class="field-ctl">';
		self::toggle_switch( 'wpfonts-precision-subset', 'wpfonts_settings[precision_subset]', ! empty( $settings['precision_subset'] ), 'wpfonts-precision-subset-t', '' );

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
		$scope = ( isset( $settings['precision_subset_scope'] ) && 'page' === (string) $settings['precision_subset_scope'] ) ? 'page' : 'headings';
		echo '<label class="field-label" for="wpfonts-subset-scope">' . esc_html__( '精准子集范围', 'wpfonts' ) . '</label>';
		echo '<select id="wpfonts-subset-scope" name="wpfonts_settings[precision_subset_scope]">';
		echo '<option value="headings"' . ( 'headings' === $scope ? ' selected="selected"' : '' ) . '>' . esc_html__( '仅标题与导航（≤300 字）', 'wpfonts' ) . '</option>';
		echo '<option value="page"' . ( 'page' === $scope ? ' selected="selected"' : '' ) . '>' . esc_html__( '整页正文与标题（≤1200 字，自动回退）', 'wpfonts' ) . '</option>';
		echo '</select>';
		echo '<label class="field-label" for="wpfonts-subset-secret">' . esc_html__( '子集签发密钥', 'wpfonts' ) . '</label>';
		$placeholder = $has_secret ? __( '已配置，留空保持不变', 'wpfonts' ) : __( '粘贴子集签发密钥', 'wpfonts' );
		echo '<input type="password" id="wpfonts-subset-secret" name="wpfonts_settings[subset_secret]" value="" autocomplete="new-password" spellcheck="false" data-wenpai-secret="1" placeholder="' . esc_attr( $placeholder ) . '">';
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
