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
		list( $html, $globals ) = self::front_context();
		$urls                   = WPFonts_Link::front_stylesheets( $settings, $html, $globals );
		if ( array() === $urls || empty( $settings['precision_subset'] ) || ! class_exists( 'WPFonts_Precision_Subset', false ) ) {
			return array( 'critical' => array(), 'stylesheets' => $urls );
		}

		$texts       = WPFonts_Precision_Subset::collect_front_texts( $html );
		$body_tokens = array();
		foreach ( array( 'cjk_fallback', 'cjk_body' ) as $role ) {
			if ( isset( $settings[ $role ] ) && 0 === strpos( (string) $settings[ $role ], 'cloud:' ) ) {
				$body_tokens[ strtolower( substr( (string) $settings[ $role ], 6 ) ) ] = true;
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
	 * @param string[] $urls Active URLs.
	 * @return array<string, bool>
	 */
	private static function active_origins( array $urls ) {
		$origins = array();
		foreach ( $urls as $url ) {
			$origin = WPFonts_Link::preconnect_origin( $url );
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
	 * Whether a normalized origin belongs to `WPFonts_Link::HOSTS`.
	 *
	 * @param string $origin Normalized `scheme://host`.
	 * @return bool
	 */
	private static function is_windfonts_origin( $origin ) {
		$host = (string) preg_replace( '#^https?://#', '', $origin );
		return in_array( $host, WPFonts_Link::HOSTS, true );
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
