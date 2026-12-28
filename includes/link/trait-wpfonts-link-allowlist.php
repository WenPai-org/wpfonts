<?php
/**
 * WPFonts Link stylesheet parsing, allowlist checks, conditional-load matchers, and settings merge.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Link_Allowlist_Trait {

	/**
	 * Map a stylesheet response to ok, missing, or unchecked.
	 *
	 * 404 means this family and subset do not exist. A CSS body contributes
	 * the first @font-face family, which is the name the browser actually uses.
	 *
	 * @param int    $code HTTP status. 0 when there was no response.
	 * @param string $body Response body.
	 * @return array{status:string,face:string}
	 */
	public static function interpret_stylesheet( $code, $body ) {
		$code = (int) $code;
		if ( 404 === $code ) {
			return array(
				'status' => 'missing',
				'face'   => '',
			);
		}
		if ( $code < 200 || $code >= 300 || ! is_string( $body ) || '' === $body ) {
			return array(
				'status' => 'unchecked',
				'face'   => '',
			);
		}
		if ( ! preg_match( '/@font-face\s*\{[^}]*font-family\s*:\s*([^;}]+)/is', $body, $matches ) ) {
			return array(
				'status' => 'unchecked',
				'face'   => '',
			);
		}
		$face = self::face_name( $matches[1] );
		if ( '' === $face ) {
			return array(
				'status' => 'unchecked',
				'face'   => '',
			);
		}
		return array(
			'status' => 'ok',
			'face'   => $face,
		);
	}

	/**
	 * CSS font-family name from a stylesheet, without quotes.
	 *
	 * @param mixed $value Raw declaration value.
	 * @return string
	 */
	public static function face_name( $value ) {
		$value = trim( (string) $value );
		$parts = explode( ',', $value );
		$value = trim( $parts[0] );
		$value = trim( $value, " \t\n\r\0\x0B\"'" );
		$value = preg_replace( '/[\x00-\x1F\x7F<>{};\\\\]/', '', $value );
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, 80 );
		}
		if ( strlen( $value ) > 80 ) {
			return substr( $value, 0, 80 );
		}
		return $value;
	}

	/**
	 * Whether a URL is an https stylesheet or signed subset WOFF2 on allowlisted WindFonts hosts.
	 *
	 * Allows `/api/css`, `/p/{slug}/index.css`, `/subset/{slug}/css`, and `/subset/{slug}.woff2`.
	 *
	 * @param string     $url      Absolute URL.
	 * @param array|null $settings Optional public settings row (may supply validated custom_cdn_host).
	 * @return bool
	 */
	public static function is_allowlisted( $url, $settings = null ) {
		$raw = (string) $url;
		if ( '' === $raw || 1 === preg_match( '/[\x00-\x20\x7F<>"\']/', $raw ) ) {
			return false;
		}
		// wp_parse_url() is not available when the CLI allowlist test loads this file.
		$parts = parse_url( $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Same shape for these https URLs, and the CLI test has no WordPress.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
			return false;
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) || ! empty( $parts['port'] ) || ! empty( $parts['fragment'] ) ) {
			return false;
		}
		$host = strtolower( (string) $parts['host'] );
		if ( ! in_array( $host, self::allowed_hosts( $settings ), true ) ) {
			return false;
		}
		$path     = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		$low_path = strtolower( $path );
		$query    = isset( $parts['query'] ) ? (string) $parts['query'] : '';
		if (
			false !== strpos( $path, '..' ) ||
			false !== strpos( $path, '\\' ) ||
			false !== strpos( $low_path, '%2e%2e' ) ||
			false !== strpos( $low_path, '%2f' ) ||
			false !== strpos( $low_path, '%5c' ) ||
			false !== strpos( $low_path, '%00' )
		) {
			return false;
		}
		$public       = '/api/css' === $path;
		$project      = (bool) preg_match( '#^/p/[a-z0-9-]+/index\.css$#', $path );
		$subset_css   = self::is_subset_css_path( $path, $query );
		$subset_woff2 = self::is_subset_woff2_path( $path, $query );
		if ( ! $public && ! $project && ! $subset_css && ! $subset_woff2 ) {
			return false;
		}
		if ( '' !== $query && preg_match( '/(^|&)(api[_-]?key|key|token|authorization|secret|subset[_-]?secret)=/i', $query ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Check whether `$url` is a strict `https://{host}/...` allowlisted URL (never relative).
	 *
	 * @param string     $url      Candidate URL.
	 * @param array|null $settings Optional public settings row.
	 * @return bool
	 */
	public static function is_https_absolute_url( $url, $settings = null ) {
		$raw = (string) $url;
		return 0 === strpos( strtolower( $raw ), 'https://' ) && self::is_allowlisted( $raw, $settings );
	}

	/**
	 * Check whether path and query match the `/subset/{font_slug}/css` endpoint.
	 *
	 * @param string $path  Parsed URL path.
	 * @param string $query Parsed URL query.
	 * @return bool
	 */
	public static function is_subset_css_path( $path, $query ) {
		if ( ! preg_match( '#^/subset/[A-Za-z0-9_-]{1,64}/css$#', (string) $path ) ) {
			return false;
		}
		return '' !== $query && (bool) preg_match( '/(^|&)(?:text|c)=[^&]+/', $query );
	}

	/**
	 * Check whether path and query match the 1-RTT `/subset/{font_slug}.woff2` endpoint.
	 *
	 * @param string $path  Parsed URL path.
	 * @param string $query Parsed URL query.
	 * @return bool
	 */
	public static function is_subset_woff2_path( $path, $query ) {
		if ( ! preg_match( '#^/subset/[A-Za-z0-9_-]{1,64}\.woff2$#', (string) $path ) ) {
			return false;
		}
		return '' !== $query && (bool) preg_match( '/(^|&)(?:text|c)=[^&]+/', $query );
	}

	/**
	 * Whether a cloud font family is referenced by site CJK roles, markup, or active styles.
	 *
	 * @param string $token    wenfeng-* token, or empty.
	 * @param string $css_face Probed @font-face family name, or empty.
	 * @param array  $settings Public settings row.
	 * @param string $html     Rendered/singular post + template HTML.
	 * @param mixed  $globals  Active Global Styles typography rules (not catalog definitions).
	 * @return bool
	 */
	public static function is_family_used( $token, $css_face, array $settings, $html = '', $globals = array() ) {
		$token    = strtolower( trim( (string) $token ) );
		$css_face = trim( (string) $css_face );

		if ( '' !== $token ) {
			$cloud_choice = 'cloud:' . $token;
			foreach ( array( 'cjk_fallback', 'cjk_body', 'cjk_heading' ) as $role_key ) {
				if ( isset( $settings[ $role_key ] ) && strtolower( (string) $settings[ $role_key ] ) === $cloud_choice ) {
					return true;
				}
			}
		}

		$haystack = is_string( $html ) ? $html : '';
		$extra    = self::flatten_style_refs( $globals );
		if ( '' !== $extra ) {
			$haystack .= "\n" . $extra;
		}
		if ( '' === $haystack ) {
			return false;
		}
		if ( '' !== $token && false !== stripos( $haystack, $token ) ) {
			return true;
		}
		if ( '' !== $css_face && false !== stripos( $haystack, $css_face ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Flatten active Global Styles values while ignoring Font Library catalog definitions.
	 *
	 * @param mixed $node Styles tree or string.
	 * @return string
	 */
	private static function flatten_style_refs( $node ) {
		if ( is_string( $node ) ) {
			$clean = preg_replace( '/@font-face\s*\{[^}]*\}/i', '', $node );
			$clean = is_string( $clean ) ? preg_replace( '/--wp--preset--font-family--[a-z0-9-]+\s*:[^;}{]+;?/i', '', $clean ) : '';
			return is_string( $clean ) ? $clean : '';
		}
		if ( ! is_array( $node ) ) {
			return '';
		}
		// Skip Font Library registration rows (`fontFace` or `slug` + `fontFamily` definition).
		if ( isset( $node['fontFace'] ) || ( isset( $node['slug'], $node['fontFamily'] ) && 2 <= count( $node ) ) ) {
			return '';
		}
		$parts = array();
		foreach ( $node as $key => $child ) {
			if ( 'fontFamilies' === $key ) {
				continue;
			}
			$flat = self::flatten_style_refs( $child );
			if ( '' !== $flat ) {
				$parts[] = $flat;
			}
		}
		return implode( ' ', $parts );
	}

	/**
	 * Merge a settings form onto the saved public row.
	 *
	 * key_status from the request is ignored. The API key is not part of this row.
	 *
	 * @param array  $prev    Saved public settings.
	 * @param array  $input   Submitted fields.
	 * @param string $surface simple|advanced.
	 * @return array
	 */
	public static function merge_public( array $prev, array $input, $surface ) {
		$surface = ( 'advanced' === $surface ) ? 'advanced' : 'simple';
		$status  = isset( $prev['key_status'] ) ? (string) $prev['key_status'] : '';
		if ( ! in_array( $status, array( '', 'valid', 'invalid', 'unreachable' ), true ) ) {
			$status = '';
		}
		$advanced = ( 'advanced' === $surface );
		$next     = array(
			'cdn_enabled'      => ( isset( $input['cdn_enabled'] ) && '1' === (string) $input['cdn_enabled'] ) ? 1 : 0,
			'region'           => self::region( $advanced && isset( $input['region'] ) ? $input['region'] : ( isset( $prev['region'] ) ? $prev['region'] : '' ) ),
			'custom_cdn_host'  => $advanced && array_key_exists( 'custom_cdn_host', $input )
				? self::clean_custom_host( $input['custom_cdn_host'] )
				: ( isset( $prev['custom_cdn_host'] ) ? self::clean_custom_host( $prev['custom_cdn_host'] ) : '' ),
			'subset'           => self::subset( $advanced && isset( $input['subset'] ) ? $input['subset'] : ( isset( $prev['subset'] ) ? $prev['subset'] : '' ) ),
			'project_slug'     => isset( $prev['project_slug'] ) ? self::token( $prev['project_slug'], 64 ) : '',
			'family'           => isset( $prev['family'] ) ? self::token( $prev['family'], 80 ) : '',
			'key_status'       => $status,
			'key_checked'      => isset( $prev['key_checked'] ) ? (int) $prev['key_checked'] : 0,
			'conditional_load'    => array_key_exists( 'conditional_load', $input )
				? ( ( '1' === (string) $input['conditional_load'] || true === $input['conditional_load'] ) ? 1 : 0 )
				: ( empty( $prev['conditional_load'] ) ? 0 : 1 ),
			'precision_subset'       => array_key_exists( 'precision_subset', $input )
				? ( ( '1' === (string) $input['precision_subset'] || true === $input['precision_subset'] ) ? 1 : 0 )
				: ( empty( $prev['precision_subset'] ) ? 0 : 1 ),
			'precision_subset_scope' => self::clean_gf_option(
				$advanced && array_key_exists( 'precision_subset_scope', $input )
					? $input['precision_subset_scope']
					: ( isset( $prev['precision_subset_scope'] ) ? $prev['precision_subset_scope'] : 'headings' ),
				array( 'headings', 'page' ),
				'headings'
			),
			'follow_wpcy_region'  => (
				array_key_exists( 'follow_wpcy_region', $input )
				&& class_exists( 'Wenpai_Admin_UI', false )
				&& method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' )
				&& Wenpai_Admin_UI::is_required_plugin_active( 'wp-china-yes' )
			)
				? ( ( '1' === (string) $input['follow_wpcy_region'] || true === $input['follow_wpcy_region'] ) ? 1 : 0 )
				: ( empty( $prev['follow_wpcy_region'] ) ? 0 : 1 ),
			'google_fonts_accel'  => array_key_exists( 'google_fonts_accel', $input )
				? ( ( '1' === (string) $input['google_fonts_accel'] || true === $input['google_fonts_accel'] ) ? 1 : 0 )
				: ( array_key_exists( 'google_fonts_accel', $prev ) ? ( empty( $prev['google_fonts_accel'] ) ? 0 : 1 ) : 1 ),
			'google_fonts_mirror' => self::clean_gf_option(
				array_key_exists( 'google_fonts_mirror', $input )
					? $input['google_fonts_mirror']
					: ( isset( $prev['google_fonts_mirror'] ) ? $prev['google_fonts_mirror'] : 'admincdn' ),
				array( 'admincdn', 'wenpai', 'feibisi', 'googleapis_cn' ),
				'admincdn'
			),
			'google_fonts_scope'  => self::clean_gf_option(
				$advanced && array_key_exists( 'google_fonts_scope', $input )
					? $input['google_fonts_scope']
					: ( isset( $prev['google_fonts_scope'] ) ? $prev['google_fonts_scope'] : 'both' ),
				array( 'both', 'frontend', 'admin' ),
				'both'
			),
		);
		if ( $advanced ) {
			$next['project_slug'] = self::token( isset( $input['project_slug'] ) ? $input['project_slug'] : '', 64 );
			$next['family']       = self::token( isset( $input['family'] ) ? $input['family'] : '', 80 );
		} elseif ( array_key_exists( 'family', $input ) ) {
			$next['family'] = self::token( $input['family'], 80 );
		}
		return $next;
	}

	/**
	 * Normalize a Google Fonts enum option without requiring other classes to be loaded.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed    $raw      Candidate value.
	 * @param string[] $allowed  Allowed enum values.
	 * @param string   $fallback Default fallback value.
	 * @return string
	 */
	private static function clean_gf_option( $raw, array $allowed, $fallback ) {
		$val = strtolower( trim( (string) $raw ) );
		return in_array( $val, $allowed, true ) ? $val : $fallback;
	}
}
