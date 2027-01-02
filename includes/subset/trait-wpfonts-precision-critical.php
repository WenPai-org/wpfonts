<?php
/**
 * 1-RTT zero-waterfall `.woff2` preload URL builder and inline critical `@font-face`
 * renderer matching `windfonts-subsetd` (`/subset/{font}.woff2?text=...&exp=...&sig=...`).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Precision_Critical_Trait {

	/**
	 * Normalize a `wenfeng-*` token or raw `subsetd` font id into a safe URL slug.
	 *
	 * @param mixed $font_slug Candidate font token or slug.
	 * @return string
	 */
	public static function normalize_subset_slug( $font_slug ) {
		$raw = trim( (string) $font_slug );
		if ( '' === $raw ) {
			return '';
		}
		if ( 0 === stripos( $raw, 'wenfeng-' ) && class_exists( 'WPFonts_Link', false ) ) {
			$norm = WPFonts_Link::package_cdn_norm( $raw );
			if ( '' !== $norm ) {
				return self::clean_font_slug( $norm );
			}
		}
		return self::clean_font_slug( $raw );
	}

	/**
	 * Build an allowlisted signed `/subset/{font}.woff2?text=...&exp=...&sig=...` URL, or empty on fallback.
	 *
	 * @param array           $settings  Public settings row (supplies region and feature switches).
	 * @param string          $font_slug Font slug (`ddjbt`, `syhtcn`, or `wenfeng-*`).
	 * @param string|string[] $inputs    Heading/navigation text or HTML fragments.
	 * @param string|null     $secret    Optional explicit HMAC secret; null reads stored secret.
	 * @param int|null        $exp       Optional explicit expiration Unix timestamp.
	 * @param bool            $vertical  Optional vertical OpenType layout flag (`vert`/`vrt2`).
	 * @return string
	 */
	public static function build_subset_woff2_url( array $settings, $font_slug, $inputs, $secret = null, $exp = null, $vertical = false ) {
		$prepared = self::prepare_subset_woff2( $settings, $font_slug, $inputs, $secret, $exp, $vertical );
		return $prepared['url'];
	}

	/**
	 * Sanitize optional `@font-face` metric-override percentage descriptors.
	 *
	 * @param array $metrics Raw metric descriptors (`size-adjust`, `ascent-override`, `descent-override`, `line-gap-override`).
	 * @return array<string, string>
	 */
	public static function sanitize_metric_overrides( array $metrics ) {
		$map = array(
			'size-adjust'       => 'size-adjust',
			'size_adjust'       => 'size-adjust',
			'sizeAdjust'        => 'size-adjust',
			'ascent-override'   => 'ascent-override',
			'ascent_override'   => 'ascent-override',
			'ascentOverride'    => 'ascent-override',
			'descent-override'  => 'descent-override',
			'descent_override'  => 'descent-override',
			'descentOverride'   => 'descent-override',
			'line-gap-override' => 'line-gap-override',
			'line_gap_override' => 'line-gap-override',
			'lineGapOverride'   => 'line-gap-override',
			'font-weight'       => 'font-weight',
			'font_weight'       => 'font-weight',
			'fontWeight'        => 'font-weight',
		);
		$out = array();
		foreach ( $metrics as $raw_key => $raw_val ) {
			$key = (string) $raw_key;
			if ( ! isset( $map[ $key ] ) || ! is_scalar( $raw_val ) ) {
				continue;
			}
			$prop = $map[ $key ];
			$val  = strtolower( trim( (string) $raw_val ) );
			if ( 'font-weight' === $prop ) {
				if ( preg_match( '/^\d{2,4}(?:\s+\d{2,4})?$/', $val ) ) {
					$out[ $prop ] = preg_replace( '/\s+/', ' ', $val );
				}
			} elseif ( 'size-adjust' !== $prop && 'normal' === $val ) {
				$out[ $prop ] = 'normal';
			} elseif ( preg_match( '/^\d{1,3}(?:\.\d{1,4})?%$/', $val ) ) {
				$out[ $prop ] = $val;
			}
		}
		return $out;
	}

	/**
	 * Build structured 1-RTT preload tag and inline `@font-face` CSS for a single face.
	 *
	 * Returns empty `url` when disabled, unkeyed, tripped by breaker, empty, or > 300 chars.
	 *
	 * @param array           $settings   Public settings row.
	 * @param string          $font_slug  Font slug (`ddjbt`, `syhtcn`, or `wenfeng-*`).
	 * @param string|string[] $inputs     Heading/navigation text or HTML fragments.
	 * @param string          $css_family CSS `@font-face` family name.
	 * @param array           $metrics    Optional metric-override percentage descriptors.
	 * @param string|null     $secret     Optional explicit HMAC secret.
	 * @param int|null        $exp        Optional explicit expiration Unix timestamp.
	 * @return array{url:string,preload_html:string,face_css:string,count:int,unicode_range:string}
	 */
	public static function build_critical_preload_and_face(
		array $settings,
		$font_slug,
		$inputs,
		$css_family = '',
		array $metrics = array(),
		$secret = null,
		$exp = null,
		$vertical = false
	) {
		$empty    = array(
			'url'           => '',
			'preload_html'  => '',
			'face_css'      => '',
			'count'         => 0,
			'unicode_range' => '',
		);
		$prepared = self::prepare_subset_woff2( $settings, $font_slug, $inputs, $secret, $exp, (bool) $vertical );
		if ( '' === $prepared['url'] || ! class_exists( 'WPFonts_Link', false ) || ! WPFonts_Link::is_https_absolute_url( $prepared['url'], $settings ) ) {
			$empty['count'] = $prepared['count'];
			return $empty;
		}

		$raw_fam = '' !== trim( (string) $css_family ) ? (string) $css_family : $prepared['slug'];
		$face    = WPFonts_Link::face_name( $raw_fam );
		$face    = str_replace( array( '"', "'", '\\', '{', '}', ';', '<', '>' ), '', $face );
		if ( '' === $face ) {
			return $empty;
		}

		$href  = function_exists( 'esc_url' ) ? esc_url( $prepared['url'] ) : htmlspecialchars( $prepared['url'], ENT_QUOTES, 'UTF-8' );
		$link  = '<link rel="preload" as="font" type="font/woff2" href="' . $href . '" crossorigin fetchpriority="high" ' . WPFonts_Link::CDN_LICENSE_ATTR . '>';
		$decls = array(
			'font-family:"' . $face . '"',
			'font-display:swap',
		);
		foreach ( self::sanitize_metric_overrides( $metrics ) as $prop => $pct ) {
			$decls[] = $prop . ':' . $pct;
		}
		$decls[] = "src:url('" . $prepared['url'] . "') format('woff2')";
		if ( '' !== $prepared['unicode_range'] ) {
			$decls[] = 'unicode-range:' . $prepared['unicode_range'];
		}

		$css = '@font-face{' . implode( ';', $decls ) . ';}';
		if ( array() === $metrics && class_exists( 'WPFonts_CJK', false ) && method_exists( 'WPFonts_CJK', 'fallback_face_rule' ) ) {
			$local_rule = WPFonts_CJK::fallback_face_rule( $face, $prepared['slug'] );
			if ( '' !== $local_rule ) {
				$css = $local_rule . $css;
			}
		}

		return array(
			'url'           => $prepared['url'],
			'preload_html'  => $link,
			'face_css'      => $css,
			'count'         => $prepared['count'],
			'unicode_range' => $prepared['unicode_range'],
		);
	}

	/**
	 * Render 1-RTT `<link rel="preload" ... fetchpriority="high">` + `<style id="wpfonts-critical-face">`.
	 *
	 * Silently returns `''` on breaker open, > 300 unique chars, 0 chars, or missing secret.
	 *
	 * @param array           $settings   Public settings row.
	 * @param string          $font_slug  Font slug (`ddjbt`, `syhtcn`, or `wenfeng-*`).
	 * @param string|string[] $inputs     Heading/navigation text or HTML fragments.
	 * @param string          $css_family CSS `@font-face` family name.
	 * @param array           $metrics    Optional metric-override percentage descriptors.
	 * @param string|null     $secret     Optional explicit HMAC secret.
	 * @param int|null        $exp        Optional explicit expiration Unix timestamp.
	 * @return string
	 */
	public static function render_critical_preload_and_face(
		array $settings,
		$font_slug,
		$inputs,
		$css_family = '',
		array $metrics = array(),
		$secret = null,
		$exp = null,
		$vertical = false
	) {
		$built = self::build_critical_preload_and_face( $settings, $font_slug, $inputs, $css_family, $metrics, $secret, $exp, (bool) $vertical );
		if ( '' === $built['url'] || '' === $built['preload_html'] || '' === $built['face_css'] ) {
			return '';
		}
		return $built['preload_html'] . "\n" . '<style id="wpfonts-critical-face">' . WPFonts_Link::CDN_CSS_LICENSE_NOTE . $built['face_css'] . '</style>';
	}

	/**
	 * Shared canonicalization, HMAC signing, and allowlist check for `.woff2` subset URLs.
	 *
	 * @param array           $settings  Settings row.
	 * @param string          $font_slug Candidate font slug.
	 * @param string|string[] $inputs    Raw inputs.
	 * @param string|null     $secret    Optional secret.
	 * @param int|null        $exp       Optional expiration timestamp.
	 * @param bool            $vertical  Vertical layout flag.
	 * @return array{url:string,slug:string,count:int,unicode_range:string}
	 */
	private static function prepare_subset_woff2( array $settings, $font_slug, $inputs, $secret = null, $exp = null, $vertical = false ) {
		$empty = array(
			'url'           => '',
			'slug'          => '',
			'count'         => 0,
			'unicode_range' => '',
		);
		if ( array_key_exists( 'cdn_enabled', $settings ) && empty( $settings['cdn_enabled'] ) ) {
			return $empty;
		}
		if ( array_key_exists( 'precision_subset', $settings ) && empty( $settings['precision_subset'] ) ) {
			return $empty;
		}
		$slug = self::normalize_subset_slug( $font_slug );
		$key  = self::resolve_secret( $secret );
		if ( '' === $slug || '' === $key || self::is_breaker_open() || ! class_exists( 'WPFonts_Link', false ) ) {
			return $empty;
		}
		$scope          = self::clean_scope( isset( $settings['precision_subset_scope'] ) ? $settings['precision_subset_scope'] : 'headings' );
		$limit          = self::max_chars_for_scope( $scope );
		$canon          = self::canonicalize( $inputs, true );
		$empty['count'] = $canon['count'];
		if ( $canon['count'] < 1 || $canon['count'] > $limit ) {
			return $empty;
		}
		$ts    = ( null !== $exp && (int) $exp > 0 ) ? (int) $exp : self::default_exp();
		$sig   = self::sign( $slug, $canon['hex'], $ts, $key );
		$host  = WPFonts_Link::host( isset( $settings['region'] ) ? $settings['region'] : 'cn', $settings );
		$chars = ( 'page' === $scope )
			? 'c=' . rawurlencode( self::encode_compact_codepoints( $canon['codepoints'] ) )
			: 'text=' . rawurlencode( $canon['text'] );
		$query = $chars . '&exp=' . rawurlencode( (string) $ts ) . '&sig=' . rawurlencode( $sig );
		if ( $vertical ) {
			$query .= '&vertical=1';
		}
		$url = 'https://' . $host . '/subset/' . rawurlencode( $slug ) . '.woff2?' . $query;
		if ( strlen( $url ) > WPFonts_Precision_Subset::MAX_SUBSET_URL_BYTES || ! WPFonts_Link::is_https_absolute_url( $url, $settings ) ) {
			return $empty;
		}
		return array(
			'url'           => $url,
			'slug'          => $slug,
			'count'         => $canon['count'],
			'unicode_range' => self::unicode_range( $canon['codepoints'] ),
		);
	}
}
