<?php
/**
 * Front-end delivery planning and `wp_resource_hints` origin helpers for WPFonts_Embed.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Embed_Hints_Trait {

	/**
	 * Collect current request markup and active Global Styles typography rules.
	 *
	 * @return array{0:string,1:mixed}
	 */
	private static function front_context() {
		$html = '';
		if ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_post' ) ) {
			$post = get_post();
			if ( is_object( $post ) && isset( $post->post_content ) ) {
				$html = (string) $post->post_content;
			}
		}
		if ( isset( $GLOBALS['_wp_current_template_content'] ) && is_string( $GLOBALS['_wp_current_template_content'] ) ) {
			$html .= "\n" . $GLOBALS['_wp_current_template_content'];
		}
		$globals = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles() : array();
		return array( $html, $globals );
	}

	/**
	 * Partition active WindFonts resources into 1-RTT critical `.woff2` subsets and static stylesheets.
	 *
	 * @param array $settings Public settings row.
	 * @return array{critical:array<int,array{url:string,preload_html:string,face_css:string}>,stylesheets:string[]}
	 */
	private static function resolve_front_plan( array $settings ) {
		if ( class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ) ) {
			return array( 'critical' => array(), 'stylesheets' => array() );
		}
		list( $html, $globals ) = self::front_context();
		$urls                   = WPFonts_Link::front_stylesheets( $settings, $html, $globals );
		if ( array() === $urls || empty( $settings['precision_subset'] ) || ! class_exists( 'WPFonts_Precision_Subset', false ) ) {
			return array( 'critical' => array(), 'stylesheets' => $urls );
		}

		$page_scope  = isset( $settings['precision_subset_scope'] ) && 'page' === (string) $settings['precision_subset_scope'];
		$texts       = $page_scope
			? WPFonts_Precision_Subset::collect_page_texts( $html )
			: WPFonts_Precision_Subset::collect_front_texts( $html );
		$body_tokens = array();
		if ( ! $page_scope ) {
			foreach ( array( 'cjk_fallback', 'cjk_body' ) as $role ) {
				if ( isset( $settings[ $role ] ) && 0 === strpos( (string) $settings[ $role ], 'cloud:' ) ) {
					$body_tokens[ strtolower( substr( (string) $settings[ $role ], 6 ) ) ] = true;
				}
			}
		}
		$by_static = self::static_face_map( $settings, $body_tokens );
		$critical  = array();
		$sheets    = array();

		foreach ( $urls as $url ) {
			if ( isset( $by_static[ $url ] ) ) {
				$meta = $by_static[ $url ];
				if ( '' !== trim( $meta['css_face'] ) ) {
					$crit = WPFonts_Precision_Subset::build_critical_preload_and_face( $settings, $meta['family'], $texts, $meta['css_face'] );
					if ( '' !== $crit['url'] ) {
						$critical[] = $crit;
						continue;
					}
				} else {
					$resolved = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, $meta['family'], $texts, $meta['subset'], '' );
					$url      = '' !== $resolved['url'] ? $resolved['url'] : $url;
				}
			}
			if ( ! in_array( $url, $sheets, true ) ) {
				$sheets[] = $url;
			}
		}
		return array( 'critical' => $critical, 'stylesheets' => $sheets );
	}

	/**
	 * Map static family stylesheet URLs to their family/subset/css_face metadata.
	 *
	 * @param array               $settings    Public settings row.
	 * @param array<string, bool> $body_tokens Cloud tokens assigned to body/fallback roles.
	 * @return array<string, array{family:string,subset:string,css_face:string}>
	 */
	private static function static_face_map( array $settings, array $body_tokens ) {
		$by_static = array();
		if ( '' === WPFonts_Link::project_slug( $settings ) ) {
			$primary_tok = WPFonts_Link::family( $settings );
			$primary_url = WPFonts_Link::embed_url( $settings );
			if ( '' !== $primary_tok && '' !== $primary_url && ! isset( $body_tokens[ $primary_tok ] ) ) {
				$by_static[ $primary_url ] = array(
					'family'   => $primary_tok,
					'subset'   => isset( $settings['subset'] ) ? (string) $settings['subset'] : 'zh-common',
					'css_face' => isset( $settings['css_face'] ) ? (string) $settings['css_face'] : '',
				);
			}
		}
		if ( class_exists( 'WPFonts_Settings', false ) ) {
			foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
				$tok = isset( $face['family'] ) ? strtolower( (string) $face['family'] ) : '';
				if ( '' === $tok || isset( $body_tokens[ $tok ] ) ) {
					continue;
				}
				$sub    = isset( $face['subset'] ) ? (string) $face['subset'] : '';
				$static = WPFonts_Link::family_stylesheet_url( $settings, $tok, $sub );
				if ( '' !== $static ) {
					$by_static[ $static ] = array(
						'family'   => $tok,
						'subset'   => $sub,
						'css_face' => isset( $face['css_face'] ) ? (string) $face['css_face'] : '',
					);
				}
			}
		}
		return $by_static;
	}

	/**
	 * Ordered unique allowlisted `https://{host}` origins from active URLs.
	 *
	 * @param string[]   $urls     Active URLs.
	 * @param array|null $settings Optional public settings row.
	 * @return array<string, bool>
	 */
	private static function active_origins( array $urls, $settings = null ) {
		$origins = array();
		foreach ( $urls as $url ) {
			$origin = WPFonts_Link::preconnect_origin( $url, $settings );
			if ( '' !== $origin ) {
				$origins[ $origin ] = true;
			}
		}
		return $origins;
	}

	/**
	 * Normalize a `wp_resource_hints` entry into a lowercase `scheme://host` string.
	 *
	 * @param mixed $entry String URL or attribute array.
	 * @return string
	 */
	private static function normalize_hint_origin( $entry ) {
		$raw = '';
		if ( is_string( $entry ) ) {
			$raw = $entry;
		} elseif ( is_array( $entry ) && isset( $entry['href'] ) && is_string( $entry['href'] ) ) {
			$raw = $entry['href'];
		}
		$raw = strtolower( rtrim( trim( $raw ), '/' ) );
		return preg_match( '#^https?://[a-z0-9.-]+$#', $raw ) ? $raw : '';
	}

	/**
	 * Whether a normalized origin belongs to `WPFonts_Link::HOSTS` or configured custom_cdn_host.
	 *
	 * @param string     $origin   Normalized `scheme://host`.
	 * @param array|null $settings Optional public settings row.
	 * @return bool
	 */
	private static function is_windfonts_origin( $origin, $settings = null ) {
		$host = (string) preg_replace( '#^https?://#', '', $origin );
		return in_array( $host, WPFonts_Link::allowed_hosts( $settings ), true );
	}

	/**
	 * Check that a critical item strictly uses `https://{host}/...` absolute URLs (never relative).
	 *
	 * @param array $item     Built critical item (`url`, `preload_html`, `face_css`).
	 * @param array $settings Public settings row.
	 * @return bool
	 */
	public static function is_safe_critical_item( array $item, array $settings = array() ) {
		$url     = isset( $item['url'] ) ? (string) $item['url'] : '';
		$preload = isset( $item['preload_html'] ) ? (string) $item['preload_html'] : '';
		$css     = isset( $item['face_css'] ) ? (string) $item['face_css'] : '';
		if ( '' === $url || '' === $preload || '' === $css || ! WPFonts_Link::is_https_absolute_url( $url, $settings ) ) {
			return false;
		}
		if ( false === strpos( $preload, 'href="https://' ) || false !== strpos( $preload, 'href="/' ) ) {
			return false;
		}
		if ( 1 === preg_match( '/url\(\s*[\'"]?(?:\/|http:|\\.\\.?\/)/i', $css ) || false === strpos( $css, "url('https://" ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether 1-RTT critical subsets are active on the current page.
	 *
	 * @param array $settings Public settings row.
	 * @return bool
	 */
	private static function has_critical_preload( array $settings ) {
		if ( self::$critical_active ) {
			return true;
		}
		if ( empty( $settings['precision_subset'] ) ) {
			return false;
		}
		$plan = self::resolve_front_plan( $settings );
		return ! empty( $plan['critical'] );
	}

	/**
	 * Enqueue external CSP-friendly stylesheet promotion script (zero inline `onload`).
	 *
	 * @return void
	 */
	private static function enqueue_async_css_helper() {
		if ( function_exists( 'wp_enqueue_script' ) && defined( 'WPFONTS_DIR_URL' ) ) {
			$ver = defined( 'WPFONTS_VERSION' ) ? WPFONTS_VERSION : null;
			wp_enqueue_script( 'wpfonts-async-css', WPFONTS_DIR_URL . 'assets/js/wpfonts-async-css.js', array(), $ver, true );
		}
	}

	/**
	 * Upgrade an existing WindFonts `wp_resource_hints` entry so `crossorigin` is always present.
	 *
	 * @param mixed  $entry  Existing hint entry.
	 * @param string $origin Canonical `https://{host}` origin.
	 * @return array
	 */
	private static function ensure_crossorigin_entry( $entry, $origin ) {
		if ( ! is_array( $entry ) ) {
			return array( 'href' => $origin, 'crossorigin' );
		}
		$entry['href'] = $origin;
		if ( ! in_array( 'crossorigin', $entry, true ) && ! array_key_exists( 'crossorigin', $entry ) ) {
			$entry[] = 'crossorigin';
		}
		return $entry;
	}
}
