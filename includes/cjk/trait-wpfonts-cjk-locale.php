<?php
/**
 * Locale-aware CJK sans-serif font recommendations and glyph-coverage hints.
 *
 * Never mutates stored user font choices. Used only for default suggestions,
 * admin selection advice, WP-CLI output, and health checks.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_CJK_Locale_Trait {

	/**
	 * Recommend the best Source Han Sans token for a WordPress locale.
	 *
	 * Mapping:
	 * - zh_CN / zh-hans / zh_SG / zh_MY -> wenfeng-syhtcn
	 * - zh_TW / zh-hant-tw              -> wenfeng-syhttw
	 * - zh_HK / zh_MO / zh-hant-hk      -> wenfeng-syhthk
	 * - ja / ja_JP                      -> wenfeng-syhtjp
	 * - everything else                 -> wenfeng-syhtcjk
	 *
	 * @param string $locale Optional locale code. Empty reads the site locale.
	 * @return string Recommended wenfeng-* catalog token.
	 */
	public static function recommended_sans_token( $locale = '' ) {
		$resolved = self::resolve_locale_code( $locale );
		if ( '' === $resolved ) {
			return 'wenfeng-syhtcjk';
		}

		$norm = strtolower( str_replace( '-', '_', $resolved ) );
		if (
			in_array( $norm, array( 'zh_cn', 'zh_hans', 'zh_sg', 'zh_my' ), true ) ||
			0 === strpos( $norm, 'zh_hans_' ) ||
			0 === strpos( $norm, 'zh_cn_' )
		) {
			return 'wenfeng-syhtcn';
		}

		if (
			in_array( $norm, array( 'zh_tw', 'zh_hant_tw' ), true ) ||
			0 === strpos( $norm, 'zh_tw_' )
		) {
			return 'wenfeng-syhttw';
		}

		if (
			in_array( $norm, array( 'zh_hk', 'zh_mo', 'zh_hant_hk', 'zh_hant_mo' ), true ) ||
			0 === strpos( $norm, 'zh_hk_' )
		) {
			return 'wenfeng-syhthk';
		}

		if ( 'ja' === $norm || 'ja_jp' === $norm || 0 === strpos( $norm, 'ja_' ) ) {
			return 'wenfeng-syhtjp';
		}

		return 'wenfeng-syhtcjk';
	}

	/**
	 * Structured metadata for the locale-recommended sans-serif token.
	 *
	 * @param string $locale Optional locale code. Empty reads the site locale.
	 * @return array{locale:string,token:string,label:string,note:string}
	 */
	public static function recommended_sans_meta( $locale = '' ) {
		$resolved = self::resolve_locale_code( $locale );
		$token    = self::recommended_sans_token( $resolved );
		$catalog  = array(
			'wenfeng-syhtcn'  => array(
				'label' => '思源黑体 CN',
				'note'  => __( '简体中文站点推荐使用 wenfeng-syhtcn，相比全量字库可节省约 60% 流量。', 'wpfonts' ),
			),
			'wenfeng-syhttw'  => array(
				'label' => '思源黑體 TW',
				'note'  => __( '繁体中文（台湾）站点推荐使用 wenfeng-syhttw，避免简体子集缺字。', 'wpfonts' ),
			),
			'wenfeng-syhthk'  => array(
				'label' => '思源黑体 HK',
				'note'  => __( '繁体中文（香港）站点推荐使用 wenfeng-syhthk，匹配香港常用繁体字形并防止缺字。', 'wpfonts' ),
			),
			'wenfeng-syhtjp'  => array(
				'label' => '思源黑体 JP',
				'note'  => __( '日文站点推荐使用 wenfeng-syhtjp，完整覆盖假名与日文常用汉字。', 'wpfonts' ),
			),
			'wenfeng-syhtcjk' => array(
				'label' => '思源黑体 CJK',
				'note'  => __( '多语种或通用站点推荐使用 wenfeng-syhtcjk，兼顾简繁日韩字符覆盖。', 'wpfonts' ),
			),
		);
		$entry    = isset( $catalog[ $token ] ) ? $catalog[ $token ] : $catalog['wenfeng-syhtcjk'];
		return array(
			'locale' => $resolved,
			'token'  => $token,
			'label'  => $entry['label'],
			'note'   => $entry['note'],
		);
	}

	/**
	 * Non-destructive health and selection advice for a settings snapshot.
	 *
	 * Reports `mismatch` when a Traditional Chinese or Japanese site only picked
	 * the Simplified-only `wenfeng-syhtcn` subset, `suggest` when no cloud family
	 * is selected yet, and `ok` otherwise.
	 *
	 * @param array|null $settings Public settings row. Null reads stored settings.
	 * @param string     $locale   Optional locale override.
	 * @return array{status:string,locale:string,recommended:string,label:string,message:string}
	 */
	public static function locale_health_hint( $settings = null, $locale = '' ) {
		if ( ! is_array( $settings ) ) {
			$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
		}
		$meta     = self::recommended_sans_meta( $locale );
		$rec      = $meta['token'];
		$selected = self::collect_configured_tokens( $settings );

		if (
			in_array( $rec, array( 'wenfeng-syhttw', 'wenfeng-syhthk', 'wenfeng-syhtjp' ), true ) &&
			in_array( 'wenfeng-syhtcn', $selected, true ) &&
			! in_array( $rec, $selected, true )
		) {
			return array(
				'status'      => 'mismatch',
				'locale'      => $meta['locale'],
				'recommended' => $rec,
				'label'       => $meta['label'],
				'message'     => sprintf(
					/* translators: 1: recommended font token, 2: font display label. */
					__( '当前站点语言建议使用 %1$s（%2$s）；目前仅选择了简体子集 wenfeng-syhtcn，港台繁体或日文字符可能缺字。既有设置不会被自动改动，可按需在设置中调整。', 'wpfonts' ),
					$rec,
					$meta['label']
				),
			);
		}

		return array(
			'status'      => ( array() === $selected ) ? 'suggest' : 'ok',
			'locale'      => $meta['locale'],
			'recommended' => $rec,
			'label'       => $meta['label'],
			'message'     => $meta['note'],
		);
	}

	/**
	 * Whether the admin screen should show the one-line `wenfeng-syhtcn` tip.
	 *
	 * Triggers strictly on Simplified Chinese locales (`zh_CN`, `zh_Hans`, etc.)
	 * when `wenfeng-syhtcjk` is currently selected, and never on `zh_TW`, `zh_HK`,
	 * `ja`, or non-Simplified locales.
	 *
	 * @param array|null $settings Public settings row. Null reads stored settings.
	 * @param string     $locale   Optional locale override.
	 * @return bool
	 */
	public static function should_suggest_syhtcn( $settings = null, $locale = '' ) {
		if ( 'wenfeng-syhtcn' !== self::recommended_sans_token( $locale ) ) {
			return false;
		}
		if ( ! is_array( $settings ) ) {
			$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
		}
		$selected = self::collect_configured_tokens( $settings );
		return in_array( 'wenfeng-syhtcjk', $selected, true );
	}

	/**
	 * Resolve an explicit or runtime WordPress locale string.
	 *
	 * @param string $locale Explicit locale, or empty.
	 * @return string
	 */
	private static function resolve_locale_code( $locale ) {
		$raw = trim( (string) $locale );
		if ( '' !== $raw ) {
			return $raw;
		}
		if ( function_exists( 'determine_locale' ) ) {
			return trim( (string) determine_locale() );
		}
		if ( function_exists( 'get_locale' ) ) {
			return trim( (string) get_locale() );
		}
		return '';
	}

	/**
	 * Collect configured wenfeng-* tokens without altering settings.
	 *
	 * @param array $settings Public settings row.
	 * @return string[]
	 */
	private static function collect_configured_tokens( array $settings ) {
		$tokens = array();
		if ( ! empty( $settings['family'] ) && is_string( $settings['family'] ) ) {
			$tokens[] = strtolower( trim( $settings['family'] ) );
		}
		if ( ! empty( $settings['families'] ) && is_array( $settings['families'] ) ) {
			foreach ( $settings['families'] as $item ) {
				if ( is_string( $item ) && '' !== trim( $item ) ) {
					$tokens[] = strtolower( trim( $item ) );
				}
			}
		}
		if ( class_exists( 'WPFonts_Settings', false ) ) {
			foreach ( WPFonts_Settings::saved_faces( $settings ) as $face ) {
				if ( ! empty( $face['family'] ) ) {
					$tokens[] = strtolower( (string) $face['family'] );
				}
			}
		}
		foreach ( self::KEYS as $key ) {
			$choice = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
			if ( 0 === strpos( $choice, 'cloud:' ) ) {
				$tokens[] = strtolower( substr( $choice, 6 ) );
			}
		}
		return array_values( array_unique( $tokens ) );
	}
}
