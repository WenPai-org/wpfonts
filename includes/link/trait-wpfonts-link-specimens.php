<?php
/**
 * WPFonts Link region/subset normalization and CDN specimen URL builders.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Link_Specimens_Trait {

	/**
	 * Keep a region id, or fall back to mainland China.
	 *
	 * @param mixed $value Raw region.
	 * @return string
	 */
	public static function region( $value ) {
		$value = strtolower( (string) $value );
		return isset( self::HOSTS[ $value ] ) ? $value : 'cn';
	}

	/**
	 * Keep a known subset id.
	 *
	 * @param mixed $value Raw subset.
	 * @return string
	 */
	public static function subset( $value ) {
		$value = strtolower( (string) $value );
		return in_array( $value, self::SUBSETS, true ) ? $value : 'zh-common';
	}

	/**
	 * Keep a short slug token: letters, digits, hyphens.
	 *
	 * @param mixed $value Raw token.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	public static function token( $value, $max ) {
		$value = strtolower( (string) $value );
		$value = preg_replace( '/[^a-z0-9-]/', '', $value );
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value, '-' );
		$max   = (int) $max;
		if ( $max > 0 && strlen( $value ) > $max ) {
			$value = rtrim( substr( $value, 0, $max ), '-' );
		}
		return $value;
	}

	/**
	 * Hostname for a region id.
	 *
	 * @param mixed $region Region id.
	 * @return string
	 */
	public static function host( $region ) {
		$region = self::region( $region );
		return self::HOSTS[ $region ];
	}

	/**
	 * Lowercase short after wenfeng- for a package id.
	 *
	 * wenfeng-xxzt stays xxzt. The CSS id and the install id stay
	 * wenfeng-*. A zip-only id is empty, so it does not invent a CDN
	 * specimen. Specimen paths use package_cdn_norm(), which may point a
	 * historical short at another fonts-packages folder.
	 *
	 * @param mixed $slug Package id or catalog fontFamily.
	 * @return string
	 */
	public static function package_norm( $slug ) {
		$token  = self::token( $slug, 80 );
		$prefix = 'wenfeng-';
		if ( '' === $token || 0 !== strpos( $token, $prefix ) ) {
			return '';
		}
		return self::token( substr( $token, strlen( $prefix ) ), 64 );
	}

	/**
	 * CDN fonts-packages directory for a wenfeng-* slug.
	 *
	 * The raw short from package_norm() is kept when it already matches the
	 * CDN folder. A listed historical short is replaced with that folder.
	 *
	 * @param mixed $slug Package id or catalog fontFamily.
	 * @return string
	 */
	public static function package_cdn_norm( $slug ) {
		$norm = self::package_norm( $slug );
		if ( '' === $norm ) {
			return '';
		}
		$map = self::cdn_norm_map();
		if ( isset( $map[ $norm ] ) ) {
			return self::token( $map[ $norm ], 64 );
		}
		if ( isset( self::CDN_SPECIMEN_ALIASES[ $norm ] ) ) {
			return self::token( self::CDN_SPECIMEN_ALIASES[ $norm ], 64 );
		}
		return $norm;
	}

	/**
	 * CDN specimen image for one wenfeng-* family.
	 *
	 * The host is WPFonts_Link::HOSTS for the site region, the same map as
	 * public CSS. Nothing else is allowed. The path is
	 * /fonts-packages/{cdn norm}/preview/{preview|card|og|fontpreview}.{webp|png}.
	 * The directory is package_cdn_norm(), so a historical short such as
	 * xxzt uses the CDN folder xzt. fontpreview is the long-text specimen
	 * (same 720×400 frame as preview). The row key for that file stays
	 * fontPreviewUrl. Ask for webp first. png is the sibling when webp is
	 * missing.
	 *
	 * @param mixed  $slug   Package id or catalog fontFamily.
	 * @param string $asset  preview, card, og, or fontpreview.
	 * @param string $format webp or png.
	 * @param mixed  $region Region id. Unknown values use cn.
	 * @return string
	 */
	public static function package_preview_url( $slug, $asset = 'preview', $format = 'webp', $region = 'cn' ) {
		$norm = self::package_cdn_norm( $slug );
		if ( '' === $norm ) {
			return '';
		}
		$asset = self::specimen_asset( $asset );
		if ( '' === $asset ) {
			return '';
		}
		$format = strtolower( (string) $format );
		if ( ! in_array( $format, array( 'webp', 'png' ), true ) ) {
			return '';
		}
		return 'https://' . self::host( $region ) . '/fonts-packages/' . $norm . '/preview/' . $asset . '.' . $format;
	}

	/**
	 * Static OG card or single-glyph vector URL under /fonts-packages/{cdn norm}/og/.
	 *
	 * Keeps /fonts-packages/{cdn norm}/preview/*.webp untouched for existing
	 * catalog and Font Library callers, while exposing the new static OG cards
	 * (og-a-light.webp, og-a-dark.webp) and glyph vector (yong.svg).
	 *
	 * @param mixed  $slug    Package id or catalog fontFamily.
	 * @param string $variant og-a-light, og-a-dark, or yong (with or without extension).
	 * @param mixed  $region  Region id. Unknown values use cn.
	 * @return string
	 */
	public static function package_og_url( $slug, $variant = 'og-a-light', $region = 'cn' ) {
		$norm = self::package_cdn_norm( $slug );
		if ( '' === $norm ) {
			return '';
		}
		$map = array(
			'og-a-light'      => 'og-a-light.webp',
			'og-a-light.webp' => 'og-a-light.webp',
			'og-a-dark'       => 'og-a-dark.webp',
			'og-a-dark.webp'  => 'og-a-dark.webp',
			'yong'            => 'yong.svg',
			'yong.svg'        => 'yong.svg',
		);
		$key = strtolower( trim( (string) $variant ) );
		if ( ! isset( $map[ $key ] ) ) {
			return '';
		}
		return 'https://' . self::host( $region ) . '/fonts-packages/' . $norm . '/og/' . $map[ $key ];
	}

	/**
	 * Static 永 glyph SVG URL under /fonts-packages/{cdn norm}/og/yong.svg.
	 *
	 * @param mixed $slug   Package id or catalog fontFamily.
	 * @param mixed $region Region id. Unknown values use cn.
	 * @return string
	 */
	public static function package_yong_svg_url( $slug, $region = 'cn' ) {
		return self::package_og_url( $slug, 'yong', $region );
	}

	/**
	 * Whether a URL is an allowlisted static OG or yong.svg asset for this norm.
	 *
	 * @param string $url  Candidate URL.
	 * @param string $norm Package CDN norm.
	 * @return bool
	 */
	public static function is_package_og_url( $url, $norm ) {
		$norm = self::token( $norm, 64 );
		if ( '' === $norm ) {
			return false;
		}
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Same shape as is_allowlisted(). The CLI test has no WordPress.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
			return false;
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) || ! empty( $parts['port'] ) || ! empty( $parts['query'] ) || ! empty( $parts['fragment'] ) ) {
			return false;
		}
		$host = strtolower( (string) $parts['host'] );
		if ( ! in_array( $host, self::HOSTS, true ) ) {
			return false;
		}
		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		$prefix = '/fonts-packages/' . $norm . '/og/';
		return in_array(
			$path,
			array(
				$prefix . 'og-a-light.webp',
				$prefix . 'og-a-dark.webp',
				$prefix . 'yong.svg',
			),
			true
		);
	}

	/**
	 * License page URL for one wenfeng-* family on wenfeng.org.
	 *
	 * The path uses package_norm() — the storefront short — because
	 * wenfeng.org /license/{norm}/ is keyed by the shop short code, not the
	 * OSS package directory (package_cdn_norm()). Empty when the slug is not
	 * a wenfeng-* token.
	 *
	 * @param mixed $slug   Package id or catalog fontFamily.
	 * @param mixed $region Unused; kept for signature symmetry.
	 * @return string
	 */
	public static function package_license_url( $slug, $region = 'cn' ) {
		unset( $region );
		$norm = self::package_norm( $slug );
		if ( '' === $norm ) {
			return '';
		}
		return 'https://wenfeng.org/license/' . $norm . '/';
	}

	/**
	 * previewUrl, cardPreviewUrl, and fontPreviewUrl for a slug, preferring webp.
	 *
	 * Derived from the CDN folder (package_cdn_norm()). A row may already
	 * carry previewUrl, cardPreviewUrl, fontPreviewUrl, or the same keys
	 * under assets. A supplied webp replaces the derived URL only when it
	 * is https, on an existing CDN host, for this same CDN folder, and has
	 * no query. A raw historical short in that path is not kept. A supplied
	 * png does not replace webp. The catalog snapshot itself stays name +
	 * fontFamily; this is the read path for a row that already has the fields.
	 * fontPreviewUrl is the long-text specimen at fontpreview.webp. It does
	 * not replace previewUrl. The installed package detail paints
	 * cardPreviewUrl only and does not render fontPreviewUrl. Catalog
	 * choice cards use the card strip. Font Library families use previewUrl.
	 *
	 * @param mixed $slug   Package id or catalog fontFamily.
	 * @param mixed $region Region id.
	 * @param mixed $row    Catalog row or metadata, or null.
	 * @return array{previewUrl:string,cardPreviewUrl:string,fontPreviewUrl:string}
	 */
	public static function package_specimen_urls( $slug, $region = 'cn', $row = null ) {
		$norm = self::package_cdn_norm( $slug );
		$out  = array(
			'previewUrl'     => '',
			'cardPreviewUrl' => '',
			'fontPreviewUrl' => '',
		);
		if ( '' === $norm ) {
			return $out;
		}
		foreach ( array( 'preview', 'card', 'fontpreview' ) as $asset ) {
			$key     = self::specimen_meta_key( $asset );
			$derived = self::package_preview_url( $slug, $asset, 'webp', $region );
			$given   = self::specimen_url_from_row( $row, $asset );
			if ( '' !== $given && self::is_package_specimen_url( $given, $norm, $asset ) && '.webp' === substr( $given, -5 ) ) {
				$out[ $key ] = $given;
				continue;
			}
			$out[ $key ] = $derived;
		}
		return $out;
	}

	/**
	 * png sibling of a webp specimen on an existing CDN host, or empty.
	 *
	 * @param string $webp webp specimen URL.
	 * @return string
	 */
	public static function specimen_png_url( $webp ) {
		$webp = (string) $webp;
		if ( '.webp' !== substr( $webp, -5 ) ) {
			return '';
		}
		$png = substr( $webp, 0, -5 ) . '.png';
		if ( ! preg_match( '#/fonts-packages/([a-z0-9-]+)/preview/(preview|card|og|fontpreview)\.png$#', $png, $matches ) ) {
			return '';
		}
		if ( ! self::is_package_specimen_url( $png, $matches[1], $matches[2] ) ) {
			return '';
		}
		return $png;
	}

	/**
	 * Whether this URL is a specimen image for this norm on an existing host.
	 *
	 * @param string $url   Candidate URL.
	 * @param string $norm  Package norm.
	 * @param string $asset preview, card, og, or fontpreview.
	 * @return bool
	 */
	public static function is_package_specimen_url( $url, $norm, $asset ) {
		$norm  = self::token( $norm, 64 );
		$asset = self::specimen_asset( $asset );
		if ( '' === $norm || '' === $asset ) {
			return false;
		}
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Same shape as is_allowlisted(). The CLI test has no WordPress.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
			return false;
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) || ! empty( $parts['port'] ) || ! empty( $parts['query'] ) || ! empty( $parts['fragment'] ) ) {
			return false;
		}
		$host = strtolower( (string) $parts['host'] );
		if ( ! in_array( $host, self::HOSTS, true ) ) {
			return false;
		}
		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		$expect = '/fonts-packages/' . $norm . '/preview/' . $asset;
		return $path === $expect . '.webp' || $path === $expect . '.png';
	}

	/**
	 * CDN file name for a specimen asset, or empty.
	 *
	 * preview, card, og, and fontpreview stay lowercase. The live object is
	 * fontpreview.webp. fontPreview is accepted as the same asset name. The
	 * row key stays fontPreviewUrl.
	 *
	 * @param mixed $asset Raw asset name.
	 * @return string
	 */
	private static function specimen_asset( $asset ) {
		$asset = strtolower( (string) $asset );
		if ( in_array( $asset, array( 'preview', 'card', 'og', 'fontpreview' ), true ) ) {
			return $asset;
		}
		return '';
	}

	/**
	 * Row key for a specimen asset.
	 *
	 * The CDN file is fontpreview. The field name stays fontPreviewUrl.
	 *
	 * @param string $asset preview, card, or fontpreview.
	 * @return string
	 */
	private static function specimen_meta_key( $asset ) {
		$asset = self::specimen_asset( $asset );
		if ( 'card' === $asset ) {
			return 'cardPreviewUrl';
		}
		if ( 'fontpreview' === $asset ) {
			return 'fontPreviewUrl';
		}
		return 'previewUrl';
	}

	/**
	 * previewUrl, cardPreviewUrl, or fontPreviewUrl already present on a row.
	 *
	 * Top-level fields win over assets.*, matching index.json either flat
	 * or nested. The caller still rejects a URL that is not this norm.
	 *
	 * @param mixed  $row   Catalog row or metadata.
	 * @param string $asset preview, card, or fontpreview.
	 * @return string
	 */
	private static function specimen_url_from_row( $row, $asset ) {
		if ( ! is_array( $row ) ) {
			return '';
		}
		$key        = self::specimen_meta_key( $asset );
		$candidates = array();
		if ( isset( $row[ $key ] ) && is_string( $row[ $key ] ) ) {
			$candidates[] = $row[ $key ];
		}
		if ( isset( $row['assets'] ) && is_array( $row['assets'] ) && isset( $row['assets'][ $key ] ) && is_string( $row['assets'][ $key ] ) ) {
			$candidates[] = $row['assets'][ $key ];
		}
		foreach ( $candidates as $url ) {
			$url = trim( $url );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return '';
	}
}
