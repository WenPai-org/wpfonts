<?php
/**
 * WPFonts Link stylesheet URLs, embed snippets, conditional front filtering, and probing.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Link_Embed_Probe_Trait {

	/**
	 * Per-request probe memo preventing duplicate HTTP GETs to the same stylesheet URL.
	 *
	 * @var array<string, array{status:string,face:string}>
	 */
	private static $probe_memo = array();

	/**
	 * Consecutive network transport failures in the current PHP request.
	 *
	 * @var int
	 */
	private static $probe_timeouts = 0;

	/**
	 * Reset in-memory stylesheet probe cache (used by CLI tests).
	 *
	 * @return void
	 */
	public static function reset_probe_cache() {
		self::$probe_memo     = array();
		self::$probe_timeouts = 0;
	}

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
	 * @param array $settings Settings row.
	 * @return string
	 */
	public static function stylesheet_url( array $settings ) {
		$host = self::host( isset( $settings['region'] ) ? $settings['region'] : 'cn', $settings );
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
		$host   = self::host( isset( $settings['region'] ) ? $settings['region'] : 'cn', $settings );
		$subset = self::subset( '' !== (string) $subset ? $subset : ( isset( $settings['subset'] ) ? $settings['subset'] : 'zh-common' ) );
		return 'https://' . $host . '/api/css?family=' . rawurlencode( $token ) . '&subset=' . rawurlencode( $subset );
	}

	/**
	 * Stylesheet URLs to print when the CDN is on (deduplicated by URL and family token).
	 *
	 * @param array  $settings Saved public settings.
	 * @param string $html     Post and template HTML, or empty.
	 * @param mixed  $globals  Active typography styles from Global Styles, or empty.
	 * @return string[]
	 */
	public static function front_stylesheets( array $settings, $html = '', $globals = array() ) {
		if ( empty( $settings['cdn_enabled'] ) ) {
			return array();
		}

		$filter_unused = ! empty( $settings['conditional_load'] ) && func_num_args() >= 2;
		$urls          = array();
		$seen_families = array();
		$primary       = self::embed_url( $settings );
		$slug          = self::project_slug( $settings );
		$primary_tok   = ( '' === $slug ) ? self::family( $settings ) : '';

		if ( '' !== $primary ) {
			$keep_primary = true;
			if ( $filter_unused ) {
				$primary_face = isset( $settings['css_face'] ) ? (string) $settings['css_face'] : '';
				if ( '' !== $primary_tok || '' !== $primary_face ) {
					$keep_primary = self::is_family_used( $primary_tok, $primary_face, $settings, $html, $globals );
				}
			}
			if ( $keep_primary ) {
				$urls[] = $primary;
				if ( '' !== $primary_tok && 0 === strpos( $primary_tok, 'wenfeng-' ) ) {
					$seen_families[ $primary_tok ] = true;
				}
			}
		}

		if ( class_exists( 'WPFonts_Settings', false ) ) {
			foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
				$face_tok = isset( $face['family'] ) ? strtolower( (string) $face['family'] ) : '';
				if ( '' === $face_tok || isset( $seen_families[ $face_tok ] ) ) {
					continue;
				}
				$face_css = isset( $face['css_face'] ) ? (string) $face['css_face'] : '';
				if ( $filter_unused && ! self::is_family_used( $face_tok, $face_css, $settings, $html, $globals ) ) {
					continue;
				}
				$subset = isset( $face['subset'] ) ? (string) $face['subset'] : '';
				$url    = self::family_stylesheet_url( $settings, $face_tok, $subset );
				if ( '' === $url || ! self::is_allowlisted( $url, $settings ) || in_array( $url, $urls, true ) ) {
					continue;
				}
				$seen_families[ $face_tok ] = true;
				$urls[]                     = $url;
			}
		}
		return $urls;
	}

	/**
	 * Copyable embed: license comment, preconnect, then the stylesheet.
	 *
	 * @param string     $url      Stylesheet URL.
	 * @param array|null $settings Optional public settings row.
	 * @return string
	 */
	public static function embed_snippet( $url, $settings = null ) {
		$origin = self::preconnect_origin( $url, $settings );
		if ( '' === $origin ) {
			return '';
		}
		$cross = self::needs_crossorigin_stylesheet( $url, $settings ) ? 'crossorigin="anonymous" ' : '';
		return self::CDN_LICENSE_NOTE . "\n"
			. '<link rel="preconnect" href="' . $origin . '" crossorigin>' . "\n"
			. '<link rel="stylesheet" href="' . $url . '" ' . $cross . self::CDN_LICENSE_ATTR . '>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Copyable preview text. The front enqueues this URL.
	}

	/**
	 * https origin for an allowlisted stylesheet or `.woff2` resource, or empty.
	 *
	 * @param string     $url      Stylesheet or `.woff2` URL.
	 * @param array|null $settings Optional public settings row.
	 * @return string
	 */
	public static function preconnect_origin( $url, $settings = null ) {
		if ( ! self::is_allowlisted( $url, $settings ) ) {
			return '';
		}
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Same shape as is_allowlisted(). The CLI test has no WordPress.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( (string) $parts['host'] );
		if ( ! in_array( $host, self::allowed_hosts( $settings ), true ) ) {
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
		if ( empty( $settings['cdn_enabled'] ) || ! self::has_target( $settings ) ) {
			return '';
		}
		$css_status = isset( $settings['css_status'] ) ? (string) $settings['css_status'] : '';
		if ( 'missing' === $css_status ) {
			return '';
		}
		$url = self::stylesheet_url( $settings );
		return self::is_allowlisted( $url, $settings ) ? $url : '';
	}

	/**
	 * Read one stylesheet and record whether it opened, plus the face name.
	 *
	 * @param array $settings Public settings.
	 * @return array{status:string,face:string}
	 */
	public static function probe_stylesheet( array $settings ) {
		return self::probe_url( self::stylesheet_url( $settings ), $settings );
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
		return self::probe_url( self::family_stylesheet_url( $settings, $family, $subset ), $settings );
	}

	/**
	 * Guarded GET of one allowlisted stylesheet with SSRF protection, memo, lock, and timeout circuit.
	 *
	 * Non-official custom CNAME hosts strictly require `wp_safe_remote_get()` with
	 * `'redirection' => 0` and `'reject_unsafe_urls' => true` to block DNS rebinding and intranet SSRF.
	 *
	 * @param string     $url      Absolute URL.
	 * @param array|null $settings Optional public settings row.
	 * @return array{status:string,face:string}
	 */
	public static function probe_url( $url, $settings = null ) {
		$unchecked = array(
			'status' => 'unchecked',
			'face'   => '',
		);
		if ( null === $settings && class_exists( 'WPFonts_Settings', false ) && function_exists( 'get_option' ) ) {
			$settings = WPFonts_Settings::get();
		}
		if ( ! self::is_allowlisted( $url, $settings ) ) {
			return $unchecked;
		}
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CLI test compatibility.
		$host  = ( is_array( $parts ) && ! empty( $parts['host'] ) ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host ) {
			return $unchecked;
		}
		$is_official = self::is_official_host( $host );
		$has_safe    = function_exists( 'wp_safe_remote_get' );
		if ( ! $is_official && ! $has_safe ) {
			return $unchecked;
		}
		if ( ! $has_safe && ! function_exists( 'wp_remote_get' ) ) {
			return $unchecked;
		}
		if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) {
			return $unchecked;
		}
		if ( class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ) ) {
			return $unchecked;
		}
		if ( isset( self::$probe_memo[ $url ] ) ) {
			return self::$probe_memo[ $url ];
		}
		if ( self::$probe_timeouts >= 2 ) {
			return $unchecked;
		}

		$lock_key = 'wpfonts_probe_lock_' . substr( md5( $url ), 0, 16 );
		$has_lock = function_exists( 'get_transient' ) && function_exists( 'set_transient' );
		if ( $has_lock ) {
			if ( '1' === (string) get_transient( $lock_key ) ) {
				return $unchecked;
			}
			set_transient( $lock_key, '1', 15 );
		}

		$http_args = array(
			'timeout'             => 4,
			'redirection'         => 0,
			'reject_unsafe_urls'  => true,
			'limit_response_size' => 65536,
			'headers'             => array(
				'Accept' => 'text/css',
			),
		);

		try {
			$response = $has_safe
				? wp_safe_remote_get( $url, $http_args )
				// wenpai-lint-disable-next-line no-sync-http-on-render -- triggered only on POST save or recheck, never on GET render.
				: wp_remote_get( $url, $http_args );
		} finally {
			if ( $has_lock ) {
				if ( function_exists( 'delete_transient' ) ) {
					delete_transient( $lock_key );
				} else {
					set_transient( $lock_key, '0', 1 );
				}
			}
		}

		if ( is_wp_error( $response ) ) {
			++self::$probe_timeouts;
			return $unchecked;
		}
		$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
		if ( 0 === $code ) {
			++self::$probe_timeouts;
			return $unchecked;
		}
		self::$probe_timeouts     = 0;
		$body                     = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $response ) : '';
		$result                   = self::interpret_stylesheet( $code, $body );
		self::$probe_memo[ $url ] = $result;
		return $result;
	}
}
