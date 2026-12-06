<?php
/**
 * Front 1-RTT critical font preload, stylesheet enqueue, and `wp_resource_hints` preconnect.
 *
 * Emits 1-RTT `<link rel="preload" as="font" type="font/woff2" ... crossorigin fetchpriority="high">`
 * + inline `<style id="wpfonts-critical-face">` for eligible heading/navigation subsets, falls back
 * 100% silently to static CDN CSS otherwise, deduplicates `preconnect` with `crossorigin` per active
 * origin, and preserves `WPFonts_Link::CDN_LICENSE_NOTE`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/embed/trait-wpfonts-embed-hints.php';
require_once __DIR__ . '/embed/trait-wpfonts-embed-preview.php';

/**
 * Enqueues WindFonts critical subsets and stylesheets on public views.
 */
class WPFonts_Embed {

	use WPFonts_Embed_Hints_Trait;
	use WPFonts_Embed_Preview_Trait;

	/**
	 * Origins already emitted via `wp_resource_hints` or fallback `<link rel="preconnect">`.
	 *
	 * @var array<string, bool>
	 */
	private static $hinted_origins = array();

	/**
	 * True once `WPFonts_Link::CDN_LICENSE_NOTE` has been echoed in `<head>` this request.
	 *
	 * @var bool
	 */
	private static $license_printed = false;

	/**
	 * Hook the front 1-RTT head preload, enqueue, and resource hints.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_critical_subsets' ), 3 );
		add_action( 'wp_head', array( __CLASS__, 'print_license_note' ), 7 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'preview_admin_bar' ), 100 );
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'wp_resource_hints', array( __CLASS__, 'resource_hints' ), 10, 2 );
			add_filter( 'style_loader_tag', array( __CLASS__, 'style_loader_tag' ), 10, 4 );
		}
	}

	/**
	 * Reset per-request resource-hint and license tracking (used by unit tests).
	 *
	 * @return void
	 */
	public static function reset_hints() {
		self::$hinted_origins  = array();
		self::$license_printed = false;
	}

	/**
	 * Inject deduplicated `<link rel="preconnect" href="https://{host}" crossorigin>`
	 * strictly for WindFonts origins actually used on the current page.
	 *
	 * @param array  $urls          Registered resource-hint URLs/arrays.
	 * @param string $relation_type Hint relation (`preconnect`, `dns-prefetch`, etc.).
	 * @return array
	 */
	public static function resource_hints( $urls, $relation_type ) {
		if ( ! is_array( $urls ) || 'preconnect' !== (string) $relation_type || is_admin() ) {
			return $urls;
		}
		$settings = WPFonts_Settings::get();
		$needed   = self::active_origins( self::active_page_urls( $settings ) );
		$out      = array();
		$emitted  = array();

		foreach ( $urls as $entry ) {
			$norm = self::normalize_hint_origin( $entry );
			if ( '' !== $norm && self::is_windfonts_origin( $norm ) ) {
				if ( ! isset( $needed[ $norm ] ) || isset( $emitted[ $norm ] ) ) {
					continue;
				}
				$emitted[ $norm ]              = true;
				self::$hinted_origins[ $norm ] = true;
				$out[]                         = self::ensure_crossorigin_entry( $entry, $norm );
				continue;
			}
			$out[] = $entry;
		}

		foreach ( array_keys( $needed ) as $origin ) {
			self::$hinted_origins[ $origin ] = true;
			if ( isset( $emitted[ $origin ] ) ) {
				continue;
			}
			$emitted[ $origin ] = true;
			$out[]              = array(
				'href' => $origin,
				'crossorigin',
			);
		}
		return $out;
	}

	/**
	 * Resolve all active WindFonts URLs (`.woff2` critical preloads, stylesheets, preview) on this page.
	 *
	 * @param array $settings Public settings row.
	 * @return string[]
	 */
	public static function active_page_urls( array $settings ) {
		$plan = self::resolve_front_plan( $settings );
		$urls = array();
		foreach ( $plan['critical'] as $item ) {
			if ( ! in_array( $item['url'], $urls, true ) ) {
				$urls[] = $item['url'];
			}
		}
		foreach ( $plan['stylesheets'] as $sheet ) {
			if ( ! in_array( $sheet, $urls, true ) ) {
				$urls[] = $sheet;
			}
		}
		$token = self::preview_request();
		if ( '' !== $token ) {
			$preview = self::preview_url( $settings, $token );
			if ( '' !== $preview && ! in_array( $preview, $urls, true ) ) {
				$urls[] = $preview;
			}
		}
		return $urls;
	}

	/**
	 * Emit 1-RTT `<link rel="preload" ... fetchpriority="high">` + `<style id="wpfonts-critical-face">`
	 * at the top of `<head>`, bypassing the 2-RTT CSS waterfall for eligible heading/navigation subsets.
	 *
	 * @return void
	 */
	public static function print_critical_subsets() {
		if ( is_admin() ) {
			return;
		}
		$settings = WPFonts_Settings::get();
		$plan     = self::resolve_front_plan( $settings );
		if ( array() === $plan['critical'] ) {
			return;
		}

		$preloads  = array();
		$faces     = array();
		$urls      = array();
		$seen_urls = array();
		$seen_css  = array();
		foreach ( $plan['critical'] as $item ) {
			$u = $item['url'];
			if ( ! isset( $seen_urls[ $u ] ) ) {
				$seen_urls[ $u ] = true;
				$urls[]          = $u;
				$preloads[]      = $item['preload_html'];
			}
			if ( ! isset( $seen_css[ $item['face_css'] ] ) ) {
				$seen_css[ $item['face_css'] ] = true;
				$faces[]                       = $item['face_css'];
			}
		}

		if ( ! self::$license_printed ) {
			echo "\n" . WPFonts_Link::CDN_LICENSE_NOTE . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed license comment.
			self::$license_printed = true;
		}
		foreach ( array_keys( self::active_origins( $urls ) ) as $origin ) {
			if ( empty( self::$hinted_origins[ $origin ] ) ) {
				self::$hinted_origins[ $origin ] = true;
				echo '<link rel="preconnect" href="' . esc_url( $origin ) . '" crossorigin>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Fallback when wp_resource_hints was skipped.
			}
		}
		foreach ( $preloads as $preload_html ) {
			echo $preload_html . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted URL escaped inside build_critical_preload_and_face().
		}
		echo '<style id="wpfonts-critical-face">' . WPFonts_Link::CDN_CSS_LICENSE_NOTE . implode( '', $faces ) . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed CSS bang comment and sanitized @font-face declarations with allowlisted URLs.
	}

	/**
	 * License comment (and fallback preconnect when `wp_resource_hints` did not run).
	 *
	 * @return void
	 */
	public static function print_license_note() {
		if ( is_admin() ) {
			return;
		}
		$settings = WPFonts_Settings::get();
		$origins  = self::active_origins( self::active_page_urls( $settings ) );
		if ( array() === $origins ) {
			return;
		}
		if ( ! self::$license_printed ) {
			echo "\n" . WPFonts_Link::CDN_LICENSE_NOTE . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed license comment.
			self::$license_printed = true;
		}
		foreach ( array_keys( $origins ) as $origin ) {
			if ( empty( self::$hinted_origins[ $origin ] ) ) {
				self::$hinted_origins[ $origin ] = true;
				echo '<link rel="preconnect" href="' . esc_url( $origin ) . '" crossorigin>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Fallback when wp_resource_hints was not run.
			}
		}
	}

	/**
	 * Enqueue active WindFonts stylesheets (static or fallback) on public views.
	 *
	 * Faces already served via 1-RTT `print_critical_subsets()` skip external CSS enqueueing.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( is_admin() ) {
			return;
		}
		$settings = WPFonts_Settings::get();
		$plan     = self::resolve_front_plan( $settings );
		$urls     = $plan['stylesheets'];
		$total    = count( $urls );
		for ( $index = 0; $index < $total; $index++ ) {
			$handle = ( 0 === $index ) ? 'wpfonts-cdn' : 'wpfonts-cdn-' . $index;
			wp_enqueue_style( $handle, $urls[ $index ], array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Allowlisted URL must stay free of ver query arg.
		}
		$token = self::preview_request();
		if ( '' !== $token ) {
			self::maybe_send_preview_nocache();
			$preview = self::preview_url( $settings, $token );
			$face    = '' !== $preview ? self::preview_face( $settings, $token ) : '';
			if ( '' !== $preview && '' !== $face ) {
				$existing = array_search( $preview, $urls, true );
				if ( false === $existing ) {
					wp_enqueue_style( 'wpfonts-preview', $preview, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Same allowlisted URL rule.
					wp_add_inline_style( 'wpfonts-preview', self::preview_css( $face, $token ) );
				} else {
					$handle = 0 === $existing ? 'wpfonts-cdn' : 'wpfonts-cdn-' . $existing;
					wp_add_inline_style( $handle, self::preview_css( $face, $token ) );
				}
			}
		}
		WPFonts_Packages::enqueue_styles();
	}

	/**
	 * Attach minifier-safe `data-windfonts-license` attribute to enqueued Windfonts stylesheets.
	 *
	 * @param string $html   Rendered `<link>` HTML tag from WordPress.
	 * @param string $handle Enqueued stylesheet handle.
	 * @param string $href   Stylesheet URL.
	 * @param string $media  Media attribute.
	 * @return string
	 */
	public static function style_loader_tag( $html, $handle, $href = '', $media = '' ) {
		unset( $media );
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		$handle = (string) $handle;
		$is_cdn = (
			'wpfonts-cdn' === $handle ||
			0 === strpos( $handle, 'wpfonts-cdn-' ) ||
			'wpfonts-preview' === $handle ||
			0 === strpos( $handle, 'wpfonts-catalog-' )
		);
		if ( ! $is_cdn ) {
			return $html;
		}
		$clean_href = html_entity_decode( (string) $href, ENT_QUOTES, 'UTF-8' );
		if ( '' !== $clean_href && ! WPFonts_Link::is_allowlisted( $clean_href ) ) {
			return $html;
		}
		if ( false !== stripos( $html, 'data-windfonts-license=' ) ) {
			return $html;
		}
		$attr = WPFonts_Link::CDN_LICENSE_ATTR;
		return (string) preg_replace_callback(
			'/(<link\b[^>]*?)\s*(\/?>)/i',
			static function ( $matches ) use ( $attr ) {
				$close = ( '/>' === $matches[2] ) ? ' />' : '>';
				return $matches[1] . ' ' . $attr . $close;
			},
			$html,
			1
		);
	}
}

WPFonts_Embed::init();
