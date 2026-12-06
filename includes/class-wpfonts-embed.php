<?php
/**
 * Front stylesheet tag and automatic `wp_resource_hints` preconnect.
 *
 * Prints allowlisted WindFonts stylesheets (static or signed precision subset),
 * injects `preconnect` with `crossorigin` only when WindFonts styles actually
 * load on the current page, and preserves `WPFonts_Link::CDN_LICENSE_NOTE`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/embed/trait-wpfonts-embed-preview.php';

/**
 * Enqueues the CDN stylesheet on public views.
 */
class WPFonts_Embed {

	use WPFonts_Embed_Preview_Trait;

	/**
	 * Origins already emitted via `wp_resource_hints` during this request.
	 *
	 * @var array<string, bool>
	 */
	private static $hinted_origins = array();

	/**
	 * Hook the front enqueue and resource hints.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_license_note' ), 7 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'preview_admin_bar' ), 100 );
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'wp_resource_hints', array( __CLASS__, 'resource_hints' ), 10, 2 );
		}
	}

	/**
	 * Reset per-request resource-hint tracking (used by unit tests).
	 *
	 * @return void
	 */
	public static function reset_hints() {
		self::$hinted_origins = array();
	}

	/**
	 * Inject `<link rel="preconnect" href="https://{host}" crossorigin>` via
	 * WordPress `wp_resource_hints` only when a WindFonts stylesheet prints.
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
		$active   = self::active_page_urls( $settings );
		if ( array() === $active ) {
			return $urls;
		}
		foreach ( $active as $sheet_url ) {
			$origin = WPFonts_Link::preconnect_origin( $sheet_url );
			if ( '' === $origin ) {
				continue;
			}
			self::$hinted_origins[ $origin ] = true;
			if ( self::hints_contain_origin( $urls, $origin ) ) {
				continue;
			}
			$urls[] = array(
				'href' => $origin,
				'crossorigin',
			);
		}
		return $urls;
	}

	/**
	 * Check whether `$urls` already carries a preconnect entry for `$origin`.
	 *
	 * @param array  $urls   Existing `wp_resource_hints` entries.
	 * @param string $origin Target https origin.
	 * @return bool
	 */
	private static function hints_contain_origin( array $urls, $origin ) {
		foreach ( $urls as $entry ) {
			if ( is_string( $entry ) && rtrim( $entry, '/' ) === $origin ) {
				return true;
			}
			if ( is_array( $entry ) && isset( $entry['href'] ) && rtrim( (string) $entry['href'], '/' ) === $origin ) {
				return true;
			}
		}
		return false;
	}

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
		$globals = array();
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$globals = wp_get_global_styles();
		}
		return array( $html, $globals );
	}

	/**
	 * Resolve active WindFonts stylesheet URLs for the current front-end page.
	 *
	 * @param array $settings Public settings row.
	 * @return string[]
	 */
	public static function active_page_urls( array $settings ) {
		list( $html, $globals ) = self::front_context();
		$urls                   = WPFonts_Link::front_stylesheets( $settings, $html, $globals );

		if ( array() !== $urls && ! empty( $settings['precision_subset'] ) && class_exists( 'WPFonts_Precision_Subset', false ) ) {
			$urls = self::upgrade_precision_urls( $settings, $urls, $html );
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
	 * Upgrade non-body static family URLs to precision-subset URLs with fallback.
	 *
	 * @param array    $settings Public settings row.
	 * @param string[] $urls     Allowlisted static stylesheet URLs.
	 * @param string   $html     Front-end HTML context.
	 * @return string[]
	 */
	private static function upgrade_precision_urls( array $settings, array $urls, $html ) {
		$texts       = WPFonts_Precision_Subset::collect_front_texts( $html );
		$body_tokens = array();
		foreach ( array( 'cjk_fallback', 'cjk_body' ) as $role ) {
			if ( isset( $settings[ $role ] ) && 0 === strpos( (string) $settings[ $role ], 'cloud:' ) ) {
				$body_tokens[ strtolower( substr( (string) $settings[ $role ], 6 ) ) ] = true;
			}
		}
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
		$out = array();
		foreach ( $urls as $url ) {
			if ( isset( $by_static[ $url ] ) ) {
				$meta     = $by_static[ $url ];
				$resolved = WPFonts_Precision_Subset::resolve_stylesheet_url( $settings, $meta['family'], $texts, $meta['subset'], $meta['css_face'] );
				$url      = '' !== $resolved['url'] ? $resolved['url'] : $url;
			}
			if ( ! in_array( $url, $out, true ) ) {
				$out[] = $url;
			}
		}
		return $out;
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
		$urls     = self::active_page_urls( $settings );
		if ( array() === $urls ) {
			return;
		}
		$origin = WPFonts_Link::preconnect_origin( $urls[0] );
		if ( '' === $origin ) {
			return;
		}
		echo "\n" . WPFonts_Link::CDN_LICENSE_NOTE . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed license comment. It contains no request data.
		if ( empty( self::$hinted_origins[ $origin ] ) ) {
			echo '<link rel="preconnect" href="' . esc_url( $origin ) . '" crossorigin>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Fallback when wp_resource_hints was not run.
		}
	}

	/**
	 * Enqueue active WindFonts stylesheets on public views.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( is_admin() ) {
			return;
		}
		$settings               = WPFonts_Settings::get();
		list( $html, $globals ) = self::front_context();
		$urls                   = WPFonts_Link::front_stylesheets( $settings, $html, $globals );
		if ( array() !== $urls && ! empty( $settings['precision_subset'] ) && class_exists( 'WPFonts_Precision_Subset', false ) ) {
			$urls = self::upgrade_precision_urls( $settings, $urls, $html );
		}
		$total = count( $urls );
		for ( $index = 0; $index < $total; $index++ ) {
			$handle = ( 0 === $index ) ? 'wpfonts-cdn' : 'wpfonts-cdn-' . $index;
			wp_enqueue_style( $handle, $urls[ $index ], array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The allowlisted URL must stay free of a ver query arg.
		}
		$token = self::preview_request();
		if ( '' !== $token ) {
			$preview = self::preview_url( $settings, $token );
			$face    = '' !== $preview ? self::preview_face( $settings, $token ) : '';
			if ( '' !== $preview && '' !== $face ) {
				$existing = array_search( $preview, $urls, true );
				if ( false === $existing ) {
					wp_enqueue_style( 'wpfonts-preview', $preview, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Same allowlisted URL rule as above.
					wp_add_inline_style( 'wpfonts-preview', self::preview_css( $face ) );
				} else {
					$handle = 0 === $existing ? 'wpfonts-cdn' : 'wpfonts-cdn-' . $existing;
					wp_add_inline_style( $handle, self::preview_css( $face ) );
				}
			}
		}
		WPFonts_Packages::enqueue_styles();
	}
}

WPFonts_Embed::init();
