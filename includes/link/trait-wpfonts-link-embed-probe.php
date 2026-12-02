<?php
/**
 * WPFonts Link stylesheet URLs, embed snippets, probing, and allowlist checks.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Link_Embed_Probe_Trait {

	/**
	 * Project slug, or empty.
	 *
	 * @param array $settings Settings row.
	 * @return string
	 */
	public static function project_slug( array $settings ) {
		$raw = isset( $settings['project_slug'] ) ? $settings['project_slug'] : '';
		return self::token( $raw, 64 );
	}

	/**
	 * Font short name, or empty.
	 *
	 * @param array $settings Settings row.
	 * @return string
	 */
	public static function family( array $settings ) {
		$raw = isset( $settings['family'] ) ? $settings['family'] : '';
		return self::token( $raw, 80 );
	}

	/**
	 * Whether the saved names can point at a real stylesheet.
	 *
	 * @param array $settings Settings row.
	 * @return bool
	 */
	public static function has_target( array $settings ) {
		return '' !== self::project_slug( $settings ) || '' !== self::family( $settings );
	}

	/**
	 * Candidate stylesheet URL. Empty only when the host cannot be built.
	 *
	 * A public URL without a font short name is still returned so the admin
	 * can explain it. embed_url() refuses to print that URL on the front.
	 *
	 * @param array $settings Settings row.
	 * @return string
	 */
	public static function stylesheet_url( array $settings ) {
		$host = self::host( isset( $settings['region'] ) ? $settings['region'] : 'cn' );
		$slug = self::project_slug( $settings );
		if ( '' !== $slug ) {
			return 'https://' . $host . '/p/' . rawurlencode( $slug ) . '/index.css';
		}

		$subset = self::subset( isset( $settings['subset'] ) ? $settings['subset'] : 'zh-common' );
		$family = self::family( $settings );
		$query  = 'subset=' . rawurlencode( $subset );
		if ( '' !== $family ) {
			$query = 'family=' . rawurlencode( $family ) . '&' . $query;
		}
		return 'https://' . $host . '/api/css?' . $query;
	}

	/**
	 * Public CSS for one wenfeng-* family. The project path is not used.
	 *
	 * @param array  $settings Settings row. Supplies the region when $subset is empty.
	 * @param string $family   Catalog token.
	 * @param string $subset   Subset id. Empty uses the settings subset.
	 * @return string
	 */
	public static function family_stylesheet_url( array $settings, $family, $subset = '' ) {
		$token = self::token( $family, 80 );
		if ( '' === $token || 0 !== strpos( $token, 'wenfeng-' ) ) {
			return '';
		}
		$host   = self::host( isset( $settings['region'] ) ? $settings['region'] : 'cn' );
		$subset = self::subset( '' !== (string) $subset ? $subset : ( isset( $settings['subset'] ) ? $settings['subset'] : 'zh-common' ) );
		return 'https://' . $host . '/api/css?family=' . rawurlencode( $token ) . '&subset=' . rawurlencode( $subset );
	}

	/**
	 * Stylesheet URLs to print when the CDN is on and the key check passed.
	 *
	 * The saved project or primary family is returned when that address is
	 * confirmed. Each additional confirmed wenfeng-* face adds its own public
	 * CSS URL. Tokens found only in post content are not added. A recorded
	 * miss returns nothing for that face.
	 *
	 * @param array  $settings Saved public settings.
	 * @param string $html     Post content, or empty.
	 * @param mixed  $globals  Font family settings from Global Styles, or empty.
	 * @return string[]
	 */
	public static function front_stylesheets( array $settings, $html = '', $globals = array() ) {
		if ( empty( $settings['cdn_enabled'] ) ) {
			return array();
		}

		unset( $html, $globals );
		$urls    = array();
		$primary = self::embed_url( $settings );
		if ( '' !== $primary ) {
			$urls[] = $primary;
		}
		if ( class_exists( 'WPFonts_Settings', false ) ) {
			foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
				$subset = isset( $face['subset'] ) ? (string) $face['subset'] : '';
				$url    = self::family_stylesheet_url( $settings, $face['family'], $subset );
				if ( '' === $url || ! self::is_allowlisted( $url ) || in_array( $url, $urls, true ) ) {
					continue;
				}
				$urls[] = $url;
			}
		}
		return $urls;
	}

	/**
	 * Copyable embed: license comment, preconnect, then the stylesheet.
	 *
	 * Empty when the URL is not an allowlisted CDN stylesheet. The host is
	 * taken from that URL, so preconnect cannot point anywhere else.
	 *
	 * @param string $url Stylesheet URL.
	 * @return string
	 */
	public static function embed_snippet( $url ) {
		$origin = self::preconnect_origin( $url );
		if ( '' === $origin ) {
			return '';
		}
		return self::CDN_LICENSE_NOTE . "\n"
			. '<link rel="preconnect" href="' . $origin . '" crossorigin>' . "\n"
			. '<link rel="stylesheet" href="' . $url . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Copyable preview text. The front enqueues this URL.
	}

	/**
	 * https origin for an allowlisted stylesheet, or empty.
	 *
	 * @param string $url Stylesheet URL.
	 * @return string
	 */
	public static function preconnect_origin( $url ) {
		if ( ! self::is_allowlisted( $url ) ) {
			return '';
		}
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Same shape as is_allowlisted(). The CLI test has no WordPress.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( (string) $parts['host'] );
		if ( ! in_array( $host, self::HOSTS, true ) ) {
			return '';
		}
		return 'https://' . $host;
	}

	/**
	 * Stylesheet URL safe to print on the front, or empty.
	 *
	 * @param array $settings Settings row. May include api_key; it is ignored.
	 * @return string
	 */
	public static function embed_url( array $settings ) {
		if ( empty( $settings['cdn_enabled'] ) ) {
			return '';
		}
		if ( ! self::has_target( $settings ) ) {
			return '';
		}
		$css_status = isset( $settings['css_status'] ) ? (string) $settings['css_status'] : '';
		if ( 'missing' === $css_status ) {
			return '';
		}
		$url = self::stylesheet_url( $settings );
		return self::is_allowlisted( $url ) ? $url : '';
	}

	/**
	 * Read one stylesheet and record whether it opened, plus the face name.
	 *
	 * A 404 is missing. A timeout or other failure is unchecked and does not
	 * invent a face name. The request is one allowlisted URL, not the catalog.
	 *
	 * @param array $settings Public settings.
	 * @return array{status:string,face:string}
	 */
	public static function probe_stylesheet( array $settings ) {
		return self::probe_url( self::stylesheet_url( $settings ) );
	}

	/**
	 * Read one family stylesheet. Does not use the project path.
	 *
	 * @param array  $settings Public settings.
	 * @param string $family   wenfeng-* token.
	 * @param string $subset   Subset id.
	 * @return array{status:string,face:string}
	 */
	public static function probe_family( array $settings, $family, $subset = '' ) {
		return self::probe_url( self::family_stylesheet_url( $settings, $family, $subset ) );
	}

	/**
	 * GET one allowlisted stylesheet.
	 *
	 * @param string $url Absolute URL.
	 * @return array{status:string,face:string}
	 */
	private static function probe_url( $url ) {
		if ( ! self::is_allowlisted( $url ) || ! function_exists( 'wp_remote_get' ) ) {
			return array(
				'status' => 'unchecked',
				'face'   => '',
			);
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 6,
				'redirection'         => 0,
				'limit_response_size' => 65536,
				'headers'             => array(
					'Accept' => 'text/css',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 'unchecked',
				'face'   => '',
			);
		}
		$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
		$body = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $response ) : '';
		return self::interpret_stylesheet( $code, $body );
	}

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
	 * Whether a URL is an https stylesheet on one of the three hosts.
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public static function is_allowlisted( $url ) {
		// wp_parse_url() is not available when the CLI allowlist test loads this file.
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Same shape for these https URLs, and the CLI test has no WordPress.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( 'https' !== $parts['scheme'] ) {
			return false;
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) || ! empty( $parts['port'] ) ) {
			return false;
		}
		$host = strtolower( (string) $parts['host'] );
		if ( ! in_array( $host, self::HOSTS, true ) ) {
			return false;
		}
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, '\\' ) ) {
			return false;
		}
		$public  = '/api/css' === $path;
		$project = (bool) preg_match( '#^/p/[a-z0-9-]+/index\\.css$#', $path );
		if ( ! $public && ! $project ) {
			return false;
		}
		if ( ! empty( $parts['query'] ) && preg_match( '/(^|&)(api[_-]?key|key|token|authorization)=/i', (string) $parts['query'] ) ) {
			return false;
		}
		return true;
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
			'cdn_enabled'  => ( isset( $input['cdn_enabled'] ) && '1' === (string) $input['cdn_enabled'] ) ? 1 : 0,
			// Region and subset only render on the advanced form; a simple
			// save keeps the stored picks instead of resetting them.
			'region'       => self::region( $advanced && isset( $input['region'] ) ? $input['region'] : ( isset( $prev['region'] ) ? $prev['region'] : '' ) ),
			'subset'       => self::subset( $advanced && isset( $input['subset'] ) ? $input['subset'] : ( isset( $prev['subset'] ) ? $prev['subset'] : '' ) ),
			'project_slug' => isset( $prev['project_slug'] ) ? self::token( $prev['project_slug'], 64 ) : '',
			'family'       => isset( $prev['family'] ) ? self::token( $prev['family'], 80 ) : '',
			'key_status'   => $status,
			'key_checked'  => isset( $prev['key_checked'] ) ? (int) $prev['key_checked'] : 0,
		);
		if ( $advanced ) {
			$next['project_slug'] = self::token( isset( $input['project_slug'] ) ? $input['project_slug'] : '', 64 );
			$next['family']       = self::token( isset( $input['family'] ) ? $input['family'] : '', 80 );
		} elseif ( array_key_exists( 'family', $input ) ) {
			// The font name field is on the simple form. The project name is not.
			$next['family'] = self::token( $input['family'], 80 );
		}
		return $next;
	}
}
