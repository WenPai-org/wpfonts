<?php
/**
 * WPFonts Admin CDN switch, region/subset/key/family/catalog field renderers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Catalog_Fields_Trait {

	/**
	 * CDN switch. Hidden 0 keeps a save while the box is off.
	 *
	 * @param bool $on Whether CDN is enabled.
	 * @return void
	 */
	private static function cdn_switch( $on ) {
		if ( class_exists( 'Wenpai_Admin_Settings', false ) ) {
			$html = Wenpai_Admin_Settings::switch_html(
				array(
					'id'          => 'wpfonts-cdn',
					'name'        => 'wpfonts_settings[cdn_enabled]',
					'checked'     => (bool) $on,
					'on'          => __( '已开启', 'wpfonts' ),
					'off'         => __( '未开启', 'wpfonts' ),
					'labelledby'  => 'wpfonts-cdn-t',
					'describedby' => 'wpfonts-cdn-d',
				)
			);
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Wenpai_Admin_Settings::switch_html().
			return;
		}
		echo '<input type="hidden" name="wpfonts_settings[cdn_enabled]" value="0">';
		echo '<input type="checkbox" id="wpfonts-cdn" name="wpfonts_settings[cdn_enabled]" value="1"' . checked( (bool) $on, true, false ) . '>';
	}

	/**
	 * Region cards.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_region_field( array $settings ) {
		$probe = self::line_probe_html();
		$html  = self::schema_field_html( 'region' );
		if ( '' !== $html ) {
			$injected = preg_replace( '#</div></div>$#', $probe . '</div></div>', $html, 1 );
			echo is_string( $injected ) ? $injected : ( $html . $probe ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Wenpai_Admin_Settings::field_html() and line_probe_html().
			echo self::schema_field_html( 'follow_wpcy_region' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Wenpai_Admin_Settings::field_html().
			self::render_custom_cdn_field( $settings );
			return;
		}
		$regions = array(
			'cn' => array( __( '中国大陆', 'wpfonts' ), __( '适合中国大陆访客', 'wpfonts' ) ),
			'hk' => array( __( '中国香港', 'wpfonts' ), __( '适合港澳台及华南访客', 'wpfonts' ) ),
			'en' => array( __( '国际', 'wpfonts' ), __( '适合海外及全球访客', 'wpfonts' ) ),
			'jp' => array( __( '日本', 'wpfonts' ), __( '适合日本及东亚访客', 'wpfonts' ) ),
		);
		echo '<div class="field wenpai-field--row"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '><div class="field-label">' . esc_html__( '区域', 'wpfonts' ) . ( class_exists( 'WPFonts_Multisite_UI', false ) ? WPFonts_Multisite_UI::provenance_badge_html( 'region' ) : '' ) . Wenpai_Admin_UI::tip_html( __( '选择文风云字体的加速线路。', 'wpfonts' ) ) . '</div><div class="field-ctl">';
		echo '<div class="choice-cards cols-2">';
		foreach ( $regions as $id => $label ) {
			$on = $settings['region'] === $id;
			echo '<label class="choice' . ( $on ? ' is-on' : '' ) . '"><input type="radio" name="wpfonts_settings[region]" value="' . esc_attr( $id ) . '"' . checked( $on, true, false ) . '><span><span class="t">' . esc_html( $label[0] ) . '</span><span class="d">' . esc_html( $label[1] ) . '</span></span></label>';
		}
		echo '</div>' . $probe . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside line_probe_html().
		self::render_custom_cdn_field( $settings );
	}

	/**
	 * Default subset.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_subset_field( array $settings ) {
		$html = self::schema_field_html( 'subset' );
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit field_html() escapes.
			return;
		}
		echo '<div class="field wenpai-field--row" id="wpfonts-subset-field"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '>';
		echo '<div class="field-label" id="wpfonts-subset-label">' . esc_html__( '字符范围', 'wpfonts' ) . ( class_exists( 'WPFonts_Multisite_UI', false ) ? WPFonts_Multisite_UI::provenance_badge_html( 'subset' ) : '' ) . '</div>';
		echo '<div class="field-ctl">';
		echo '<div class="choice-cards wpfonts-subset-list" role="radiogroup" aria-labelledby="wpfonts-subset-label">';
		foreach ( self::subset_choices() as $id => $choice ) {
			$on = $settings['subset'] === $id;
			echo '<label class="choice' . ( $on ? ' is-on' : '' ) . '">';
			echo '<input type="radio" name="wpfonts_settings[subset]" value="' . esc_attr( $id ) . '"' . checked( $on, true, false ) . '>';
			echo '<span><span class="t">' . esc_html( $choice['label'] ) . '</span><span class="d">' . esc_html( $choice['hint'] ) . '</span></span>';
			echo '</label>';
		}
		echo '</div>';
		echo '<p class="hint">' . esc_html__( '字符范围决定远程字体包的大小，范围越小包越小。', 'wpfonts' ) . '</p>';
		echo '</div></div>';
	}

	/**
	 * Four subset labels. The strings are the product copy for this screen.
	 *
	 * @return array<string, array{label:string, hint:string}>
	 */
	private static function subset_choices() {
		return array(
			'en'        => array(
				'label' => __( '西文', 'wpfonts' ),
				'hint'  => __( '体积最小，主要覆盖拉丁字符。', 'wpfonts' ),
			),
			'zh-common' => array(
				'label' => __( '常用中文', 'wpfonts' ),
				'hint'  => __( '日常中文站点够用，体积适中。', 'wpfonts' ),
			),
			'zh'        => array(
				'label' => __( '较全中文', 'wpfonts' ),
				'hint'  => __( '生僻字更多，体积明显更大。', 'wpfonts' ),
			),
			'full'      => array(
				'label' => __( '全量', 'wpfonts' ),
				'hint'  => __( '最大包，仅在确实需要时使用。', 'wpfonts' ),
			),
		);
	}

	/**
	 * Catalog status lines. The new strings are the Foundry copy for this screen.
	 *
	 * @return array{loading:string,fail:string,empty:string,loaded:string,updating:string,updated:string,stale:string,note:string,refresh:string,missing:string}
	 */
	private static function catalog_messages() {
		return array(
			'loading'  => __( '正在加载字体目录', 'wpfonts' ),
			'fail'     => __( '暂时读不到字体目录。你可以手动填写字体名，稍后再试。', 'wpfonts' ),
			'empty'    => __( '没有匹配的字体。改个词，或手动填写。', 'wpfonts' ),
			'loaded'   => __( '结果来自已加载页', 'wpfonts' ),
			'updating' => __( '正在更新字体目录', 'wpfonts' ),
			'updated'  => __( '字体目录已更新。', 'wpfonts' ),
			'stale'    => __( '暂时更新不了，仍显示上次保存的目录。稍后再试。', 'wpfonts' ),
			'refresh'  => __( '更新字体目录', 'wpfonts' ),
			'missing'  => __( '还没有字体目录。可点「更新字体目录」再试，或先手填字体名。', 'wpfonts' ),
		);
	}

	/**
	 * Masked API key. Empty submit keeps the saved value.
	 *
	 * @param bool   $has_key Whether a key is stored.
	 * @param string $state   View state.
	 * @return void
	 */
	private static function render_key_field( $has_key, $state, $cdn_on = true ) {
		echo '<div class="field wenpai-field--row"'; self::cdn_depends(); echo $cdn_on ? '>' : ' hidden inert data-wenpai-dep-hidden>';
		echo '<label class="field-label" for="wpfonts-api-key">' . esc_html__( '文风 API Key', 'wpfonts' ) . '</label><div class="field-ctl">';
		$placeholder = $has_key ? __( '留空表示不修改', 'wpfonts' ) : __( '粘贴文风 API Key', 'wpfonts' );
		echo '<input type="password" id="wpfonts-api-key" name="wpfonts_settings[api_key]" value="" autocomplete="new-password" spellcheck="false" data-wenpai-secret="1" placeholder="' . esc_attr( $placeholder ) . '">';
		if ( $has_key ) {
			$mask = WPFonts_Settings::mask( WPFonts_Settings::api_key() );
			if ( 'invalid' === $state ) {
				echo '<p class="hint is-bad">' . esc_html__( '文风 API Key 无效。已保存的 Key 不再完整显示，请到文风重新复制 Key。', 'wpfonts' ) . '</p>';
			} elseif ( 'ok' === $state || 'incomplete' === $state ) {
				echo '<p class="hint is-ok">';
				if ( '' !== $mask ) {
					/* translators: %s: masked API key, first and last characters only. */
					echo esc_html( sprintf( __( '已保存，这里显示 %s。验证通过。', 'wpfonts' ), $mask ) );
				} else {
					esc_html_e( '已保存。页面上不再显示完整内容。', 'wpfonts' );
				}
				echo '</p>';
			} else {
				echo '<p class="hint">';
				esc_html_e( '已保存。留空表示不修改。', 'wpfonts' );
				echo '</p>';
			}
			echo '<label class="wenpai-field__clear"><input type="checkbox" name="wpfonts_settings[clear_api_key]" value="1"> ' . esc_html__( '清除已保存的 Key', 'wpfonts' ) . '</label>';
		} else {
			echo '<p class="hint">' . esc_html__( '可留空。未填写时前台按免费额度加载文风字体；填写后可验证正式额度。', 'wpfonts' ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Optional font short name for public /api/css.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_family_field( array $settings ) {
		$html = self::schema_field_html( 'family' );
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit field_html() escapes.
			return;
		}
		echo '<div class="field wenpai-field--row"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '>';
		echo '<label class="field-label" for="wpfonts-family">' . esc_html__( '字体名', 'wpfonts' ) . '</label>';
		echo '<div class="field-ctl">';
		echo '<input type="text" id="wpfonts-family" name="wpfonts_settings[family]" value="' . esc_attr( $settings['family'] ) . '" placeholder="' . esc_attr__( '输入字体标识', 'wpfonts' ) . '" autocomplete="off" spellcheck="false">';
		echo '<p class="hint">' . esc_html__( '也可直接填写字体标识。填了项目名后，公开地址可以不填字体名。', 'wpfonts' ) . '</p>';
		echo '</div></div>';
	}

	/**
	 * Directory picker. Selecting a row writes fontFamily into the font name field.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_catalog_field( array $settings ) {
		$messages = self::catalog_messages();
		$result   = WPFonts_Catalog::read( 1, '' );
		$fonts    = ( ! empty( $result['ok'] ) && isset( $result['fonts'] ) && is_array( $result['fonts'] ) ) ? $result['fonts'] : array();
		$fonts    = self::annotate_catalog_fonts( $fonts, $settings );
		$failed   = empty( $result['ok'] );
		$family   = isset( $settings['family'] ) ? (string) $settings['family'] : '';
		$selected = array();
		foreach ( WPFonts_Settings::saved_faces( $settings ) as $face ) {
			$selected[] = $face['family'];
		}
		if ( '' !== $family && 0 === strpos( $family, 'wenfeng-' ) && ! in_array( $family, $selected, true ) ) {
			$selected[] = $family;
		}
		$visible = array();
		foreach ( $fonts as $font ) {
			if ( isset( $font['fontFamily'] ) ) {
				$visible[] = (string) $font['fontFamily'];
			}
		}

		echo '<div class="field wenpai-field--row" id="wpfonts-catalog-field"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '>';
		echo '<div class="field-label" id="wpfonts-catalog-label">' . esc_html__( '选用字体', 'wpfonts' ) . '</div>';
		echo '<div class="field-ctl">';
		echo '<input type="hidden" name="wpfonts_settings[families_form]" value="1">';
		echo '<div id="wpfonts-family-holds">';
		foreach ( $selected as $token ) {
			if ( in_array( $token, $visible, true ) ) {
				continue;
			}
			echo '<input type="hidden" name="wpfonts_settings[families][]" value="' . esc_attr( $token ) . '">';
		}
		echo '</div>';
		echo '<p class="field-help">' . esc_html__( '从下方勾选所需文风字体，或在「字体名」里手动填写。选中的字体会写进前台加载的样式地址，支持多选。目录每月自动更新一次，需要时可点击「更新字体目录」手动刷新。', 'wpfonts' ) . '</p>';
		echo '<p class="wpfonts-catalog-actions"><button type="button" class="btn btn-secondary" id="wpfonts-catalog-refresh">' . esc_html( $messages['refresh'] ) . '</button></p>';
		echo '<input type="search" id="wpfonts-catalog-search" placeholder="' . esc_attr__( '搜索字体名', 'wpfonts' ) . '" aria-label="' . esc_attr__( '搜索字体名', 'wpfonts' ) . '" autocomplete="off" spellcheck="false" aria-controls="wpfonts-catalog-list">';
		echo '<div id="wpfonts-catalog" data-preview-base="' . esc_url( home_url( '/' ) ) . '" data-preview-label="' . esc_attr__( '前台预览', 'wpfonts' ) . '" data-source-label="' . esc_attr__( '字体详情', 'wpfonts' ) . '" data-license-label="' . esc_attr__( '授权协议', 'wpfonts' ) . '" data-copy-done="' . esc_attr__( '已复制', 'wpfonts' ) . '" data-copy-title="' . esc_attr__( '复制标识', 'wpfonts' ) . '" data-loading="' . esc_attr( $messages['loading'] ) . '" data-fail="' . esc_attr( $messages['fail'] ) . '" data-empty="' . esc_attr( $messages['empty'] ) . '" data-loaded="' . esc_attr( $messages['loaded'] ) . '" data-updating="' . esc_attr( $messages['updating'] ) . '" data-updated="' . esc_attr( $messages['updated'] ) . '" data-stale="' . esc_attr( $messages['stale'] ) . '" data-glyph="' . esc_attr__( '字形预览', 'wpfonts' ) . '" data-glyph-sample="' . esc_attr__( '永和九年', 'wpfonts' ) . '">';
		if ( $failed ) {
			echo '<p class="hint" id="wpfonts-catalog-status">' . esc_html( $messages['missing'] ) . '</p>';
		} elseif ( array() === $fonts ) {
			echo '<p class="hint" id="wpfonts-catalog-status">' . esc_html( $messages['empty'] ) . '</p>';
		} else {
			echo '<p class="hint" id="wpfonts-catalog-status" hidden>' . esc_html( $messages['loading'] ) . '</p>';
		}
		echo '<div id="wpfonts-catalog-list" class="choice-cards wpfonts-catalog-list" role="group" aria-labelledby="wpfonts-catalog-label"';
		if ( $failed || array() === $fonts ) {
			echo ' hidden';
		}
		echo '>';
		foreach ( $fonts as $font ) {
			$id = $font['fontFamily'];
			$on = in_array( $id, $selected, true );
			self::render_catalog_choice( $font, $on );
		}
		echo '</div>';
		echo '<p class="hint" id="wpfonts-catalog-scope" hidden>' . esc_html( $messages['loaded'] ) . '</p>';
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $fonts, JSON_HEX_TAG | JSON_HEX_AMP ) : false;
		if ( ! is_string( $json ) ) {
			$json = '[]';
		}
		echo '<script type="application/json" id="wpfonts-catalog-data">';
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG | JSON_HEX_AMP prevents script break-out.
		echo '</script>';
		echo '</div></div></div>';
	}

	/**
	 * One catalog checkbox. A known CSS face paints a glyph sample.
	 *
	 * @param array $font Catalog row. May include cssFace and cssUrl.
	 * @param bool  $on   Whether the family is selected.
	 * @return void
	 */
	private static function render_catalog_choice( array $font, $on ) {
		$id      = isset( $font['fontFamily'] ) ? (string) $font['fontFamily'] : '';
		$name    = isset( $font['name'] ) ? (string) $font['name'] : $id;
		$css     = isset( $font['cssFace'] ) ? (string) $font['cssFace'] : '';
		$url     = isset( $font['cssUrl'] ) ? (string) $font['cssUrl'] : '';
		$card    = isset( $font['cardPreviewUrl'] ) ? (string) $font['cardPreviewUrl'] : '';
		$preview = isset( $font['previewUrl'] ) ? (string) $font['previewUrl'] : '';
		$style   = self::glyph_family_style( $css );
		$has_css = '' !== $style;
		$has_img = self::specimen_url_ok( $card );
		echo '<label class="choice' . ( $on ? ' is-on' : '' ) . '"';
		if ( $has_css ) {
			echo ' data-css-face="' . esc_attr( $css ) . '"';
		}
		if ( '' !== $url ) {
			echo ' data-css-url="' . esc_attr( $url ) . '"';
		}
		if ( $has_img ) {
			echo ' data-card-url="' . esc_attr( $card ) . '"';
		}
		if ( self::specimen_url_ok( $preview ) ) {
			echo ' data-preview-url="' . esc_attr( $preview ) . '"';
		}
		echo '>';
		echo '<input type="checkbox" name="wpfonts_settings[families][]" value="' . esc_attr( $id ) . '"' . checked( $on, true, false ) . '>';
		if ( $has_img ) {
			self::render_specimen_image( $card, $name );
		}
		echo '<span class="wpfonts-choice-text">';
		echo '<span class="t wpfonts-glyph"';
		if ( $has_css && ! $has_img ) {
			echo ' style="' . esc_attr( $style ) . '"';
		}
		echo '>' . esc_html( $name ) . '</span>';
		$display = method_exists( __CLASS__, 'suite_display' ) ? self::suite_display() : array();
		$wl_hide = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		echo '<span class="d"><button type="button" class="wpfonts-token" data-wenpai-copy-text="' . esc_attr( $id ) . '" data-done-label="' . esc_attr__( '已复制', 'wpfonts' ) . '" title="' . esc_attr__( '复制标识', 'wpfonts' ) . '">' . esc_html( $id ) . '</button>';
		echo '<a class="wpfonts-preview-link" href="' . esc_url( add_query_arg( array( 'wpfonts_preview' => $id ), home_url( '/' ) ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '前台预览', 'wpfonts' ) . ' <span aria-hidden="true">↗</span></a>';
		if ( ! $wl_hide ) {
			$src_href = class_exists( 'Wenpai_Admin_UI', false )
				? Wenpai_Admin_UI::outbound_url( 'https://app.windfonts.com/fonts/' . rawurlencode( (string) preg_replace( '/^wenfeng-/', '', $id ) ), 'wpfonts', 'catalog_detail', $display )
				: 'https://app.windfonts.com/fonts/' . rawurlencode( (string) preg_replace( '/^wenfeng-/', '', $id ) );
			echo '<a class="wpfonts-source-link" href="' . esc_url( $src_href ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '字体详情', 'wpfonts' ) . ' <span aria-hidden="true">↗</span></a>';
		}
		if ( ! $wl_hide && isset( $font['licenseUrl'] ) && '' !== $font['licenseUrl'] ) {
			echo '<a class="wpfonts-license-link" href="' . esc_url( $font['licenseUrl'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '授权协议', 'wpfonts' ) . ' <span aria-hidden="true">↗</span></a>';
		}
		echo '</span>';
		if ( $has_css ) {
			echo '<span class="wpfonts-specimen-fallback"';
			if ( $has_img ) {
				echo ' hidden';
			}
			echo '>';
			echo '<span class="meta wpfonts-glyph-label">' . esc_html__( '字形预览', 'wpfonts' ) . '</span>';
			echo '<span class="wpfonts-glyph-sample wpfonts-glyph" style="' . esc_attr( $style ) . '">' . esc_html__( '永和九年', 'wpfonts' ) . '</span>';
			echo '</span>';
		}
		echo '</span></label>';
	}
}
