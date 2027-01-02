<?php
/**
 * Edge precision subsetting client for headings, navigation, and display faces.
 *
 * Signs `<font>|<sorted_hex>|<exp>` with HMAC-SHA256 for `windfonts-subsetd`,
 * supports 1-RTT `.woff2` preload + inline `@font-face` as well as `/subset/{slug}/css`,
 * and falls back 100% silently to standard static CDN CSS whenever disabled, unkeyed,
 * tripped by the circuit breaker, empty, or over 300 unique codepoints.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wpfonts-precision-canonical.php';
require_once __DIR__ . '/trait-wpfonts-precision-page.php';
require_once __DIR__ . '/trait-wpfonts-precision-critical.php';

class WPFonts_Precision_Subset {

	use WPFonts_Precision_Canonical_Trait;
	use WPFonts_Precision_Page_Trait;
	use WPFonts_Precision_Critical_Trait;

	const MAX_UNIQUE_CHARS      = 300;
	const MAX_PAGE_UNIQUE_CHARS = 1200;
	const MAX_SUBSET_URL_BYTES  = 3072;
	const DEFAULT_TTL           = 86400;
	const BREAKER_TRANSIENT     = 'wpfonts_subset_breaker';

	/**
	 * In-memory circuit breaker flag.
	 *
	 * @var bool
	 */
	private static $breaker_tripped = false;

	/**
	 * Validate a subset font slug against path traversal and unsafe characters.
	 *
	 * @param mixed $font_slug Candidate font slug.
	 * @return string
	 */
	public static function clean_font_slug( $font_slug ) {
		$slug = trim( (string) $font_slug );
		if ( '' === $slug || false !== strpos( $slug, '..' ) ) {
			return '';
		}
		return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $slug ) ? $slug : '';
	}

	/**
	 * Compute HMAC-SHA256 signature (`<font_slug>|<sorted_hex>|<exp>`).
	 *
	 * @param string $font_slug  Font identifier in the URL path.
	 * @param string $sorted_hex Canonical comma-separated lowercase 4+ hex codepoints.
	 * @param int    $exp        Expiration Unix timestamp.
	 * @param string $secret     Shared HMAC secret.
	 * @return string
	 */
	public static function sign( $font_slug, $sorted_hex, $exp, $secret ) {
		return hash_hmac( 'sha256', (string) $font_slug . '|' . (string) $sorted_hex . '|' . (string) (int) $exp, (string) $secret );
	}

	/**
	 * Bucketed expiration timestamp so same-day visitors share edge cache hits.
	 *
	 * @param int|null $now Optional current Unix timestamp.
	 * @return int
	 */
	public static function default_exp( $now = null ) {
		$ts = ( null !== $now ) ? (int) $now : time();
		return ( (int) floor( $ts / self::DEFAULT_TTL ) + 2 ) * self::DEFAULT_TTL;
	}

	/**
	 * Trip the upstream subset circuit breaker.
	 *
	 * @param int $ttl Cooldown seconds.
	 * @return void
	 */
	public static function trip_breaker( $ttl = 300 ) {
		self::$breaker_tripped = true;
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::BREAKER_TRANSIENT, '1', max( 10, (int) $ttl ) );
		}
	}

	/**
	 * Clear the upstream subset circuit breaker.
	 *
	 * @return void
	 */
	public static function reset_breaker() {
		self::$breaker_tripped = false;
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::BREAKER_TRANSIENT );
		}
	}

	/**
	 * Whether precision subsetting is bypassed due to upstream health.
	 *
	 * @return bool
	 */
	public static function is_breaker_open() {
		$open = self::$breaker_tripped;
		if ( ! $open && function_exists( 'get_transient' ) ) {
			$open = ( '1' === (string) get_transient( self::BREAKER_TRANSIENT ) );
		}
		return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'wpfonts_subset_breaker_open', $open ) : $open;
	}

	/**
	 * Build an allowlisted signed `/subset/{font_slug}/css` URL, or empty when ineligible.
	 *
	 * @param array           $settings   Public settings (supplies region).
	 * @param string          $font_slug  Font slug (`syhtcn`, `ddjbt`, etc.).
	 * @param string|string[] $inputs     Heading/navigation text or HTML fragments.
	 * @param string          $css_family Optional `@font-face` family parameter.
	 * @param string|null     $secret     Optional explicit secret; null reads stored secret.
	 * @param int|null        $exp        Optional explicit expiration Unix timestamp.
	 * @param bool            $strip_html Whether to strip HTML tags and decode entities before canonicalization.
	 * @return string
	 */
	public static function build_subset_css_url( array $settings, $font_slug, $inputs, $css_family = '', $secret = null, $exp = null, $strip_html = true ) {
		$slug = self::normalize_subset_slug( $font_slug );
		$key  = self::resolve_secret( $secret );
		if ( '' === $slug || '' === $key || self::is_breaker_open() || ! class_exists( 'WPFonts_Link', false ) ) {
			return '';
		}
		$canon = self::canonicalize( $inputs, (bool) $strip_html );
		return self::build_subset_css_url_from_canon( $settings, $slug, $canon, $css_family, $key, $exp );
	}

	/**
	 * Assemble a signed `/subset/{slug}/css` URL directly from an already-canonicalized character set.
	 *
	 * Avoids double `strip_tags()` truncation when `&lt;` decodes to `<` on first pass.
	 *
	 * @param array    $settings   Public settings row.
	 * @param string   $slug       Normalized font slug.
	 * @param array    $canon      Canonicalize result array.
	 * @param string   $css_family Optional CSS font-family name.
	 * @param string   $key        Resolved HMAC secret.
	 * @param int|null $exp        Optional explicit expiration timestamp.
	 * @return string
	 */
	private static function build_subset_css_url_from_canon( array $settings, $slug, array $canon, $css_family, $key, $exp = null ) {
		$scope = self::clean_scope( isset( $settings['precision_subset_scope'] ) ? $settings['precision_subset_scope'] : 'headings' );
		$limit = self::max_chars_for_scope( $scope );
		if ( $canon['count'] < 1 || $canon['count'] > $limit ) {
			return '';
		}
		$ts    = ( null !== $exp && (int) $exp > 0 ) ? (int) $exp : self::default_exp();
		$sig   = self::sign( $slug, $canon['hex'], $ts, $key );
		$fam   = '' !== trim( (string) $css_family ) ? WPFonts_Link::face_name( $css_family ) : $slug;
		$fam   = '' !== $fam ? $fam : $slug;
		$host  = WPFonts_Link::host( isset( $settings['region'] ) ? $settings['region'] : 'cn', $settings );
		$chars = ( 'page' === $scope )
			? 'c=' . rawurlencode( self::encode_compact_codepoints( $canon['codepoints'] ) )
			: 'text=' . rawurlencode( $canon['text'] );
		$query = $chars . '&family=' . rawurlencode( $fam ) . '&sig=' . rawurlencode( $sig ) . '&exp=' . rawurlencode( (string) $ts );
		$url   = 'https://' . $host . '/subset/' . rawurlencode( $slug ) . '/css?' . $query;
		if ( strlen( $url ) > self::MAX_SUBSET_URL_BYTES ) {
			return '';
		}
		return WPFonts_Link::is_allowlisted( $url, $settings ) ? $url : '';
	}

	/**
	 * Resolve precision subset URL with 100% fallback to standard static CDN CSS.
	 *
	 * @param array           $settings        Public settings row.
	 * @param string          $family_token    `wenfeng-*` family token.
	 * @param string|string[] $inputs          Heading/navigation text or HTML.
	 * @param string          $subset_override Static subset fallback id.
	 * @param string          $css_family      CSS `@font-face` name.
	 * @param string|null     $secret          Optional explicit HMAC secret.
	 * @param int|null        $exp             Optional explicit expiration timestamp.
	 * @return array{url:string,mode:string,count:int,license_note:string,license_attr:string}
	 */
	public static function resolve_stylesheet_url( array $settings, $family_token, $inputs, $subset_override = '', $css_family = '', $secret = null, $exp = null ) {
		$note = class_exists( 'WPFonts_Link', false ) ? WPFonts_Link::CDN_LICENSE_NOTE : '';
		$attr = class_exists( 'WPFonts_Link', false ) ? WPFonts_Link::CDN_LICENSE_ATTR : '';
		if ( empty( $settings['cdn_enabled'] ) || ! class_exists( 'WPFonts_Link', false ) ) {
			return array( 'url' => '', 'mode' => 'none', 'count' => 0, 'license_note' => $note, 'license_attr' => $attr );
		}
		$static = WPFonts_Link::family_stylesheet_url( $settings, $family_token, $subset_override );
		if ( '' === $static || ! WPFonts_Link::is_allowlisted( $static, $settings ) ) {
			return array( 'url' => '', 'mode' => 'none', 'count' => 0, 'license_note' => $note, 'license_attr' => $attr );
		}
		$canon = self::canonicalize( $inputs, true );
		if ( empty( $settings['precision_subset'] ) ) {
			return array( 'url' => $static, 'mode' => 'static', 'count' => $canon['count'], 'license_note' => $note, 'license_attr' => $attr );
		}
		$slug = self::normalize_subset_slug( $family_token );
		$key  = self::resolve_secret( $secret );
		if ( '' === $slug || '' === $key || self::is_breaker_open() ) {
			return array( 'url' => $static, 'mode' => 'static', 'count' => $canon['count'], 'license_note' => $note, 'license_attr' => $attr );
		}
		$fam        = '' !== trim( (string) $css_family ) ? $css_family : $family_token;
		$subset_url = self::build_subset_css_url_from_canon( $settings, $slug, $canon, $fam, $key, $exp );
		if ( '' === $subset_url ) {
			return array( 'url' => $static, 'mode' => 'static', 'count' => $canon['count'], 'license_note' => $note, 'license_attr' => $attr );
		}
		return array( 'url' => $subset_url, 'mode' => 'subset', 'count' => $canon['count'], 'license_note' => $note, 'license_attr' => $attr );
	}

	/**
	 * Render an allowlisted stylesheet embed preserving `WPFonts_Link::CDN_LICENSE_NOTE`.
	 *
	 * @param string $url Candidate `/subset/` or static `/api/css` URL.
	 * @return string
	 */
	public static function render_embed_html( $url ) {
		return class_exists( 'WPFonts_Link', false ) ? WPFonts_Link::embed_snippet( (string) $url ) : '';
	}

	/**
	 * Collect heading, title, and navigation strings from front-end HTML (excluding `#wpadminbar`).
	 *
	 * @param string $html Post and template HTML.
	 * @return string[]
	 */
	public static function collect_front_texts( $html = '' ) {
		$texts = array();
		if ( function_exists( 'get_bloginfo' ) ) {
			$texts[] = (string) get_bloginfo( 'name' );
		}
		if ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_the_title' ) ) {
			$texts[] = (string) get_the_title();
		}
		if ( is_string( $html ) && '' !== $html ) {
			$clean_html = self::strip_non_content_blocks( $html );
			if ( '' !== $clean_html && preg_match_all( '#<(h[1-6]|nav)\b[^>]*>.*?</\1>#is', $clean_html, $matches ) ) {
				foreach ( $matches[0] as $fragment ) {
					$texts[] = $fragment;
				}
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpfonts_precision_subset_texts', $texts, $html );
			if ( is_array( $filtered ) ) {
				$texts = $filtered;
			}
		}
		return $texts;
	}

	/**
	 * Resolve a clean HMAC secret from explicit input, Settings option, or constant.
	 *
	 * @param string|null $secret Explicit secret or null.
	 * @return string
	 */
	private static function resolve_secret( $secret = null ) {
		if ( null !== $secret ) {
			$raw = preg_replace( '/\s+/', '', trim( (string) $secret ) );
			return ( is_string( $raw ) && strlen( $raw ) >= 8 && strlen( $raw ) <= 256 ) ? $raw : '';
		}
		if ( class_exists( 'WPFonts_Settings', false ) && method_exists( 'WPFonts_Settings', 'subset_secret' ) ) {
			return WPFonts_Settings::subset_secret();
		}
		if ( defined( 'WPFONTS_SUBSET_SECRET' ) && is_string( WPFONTS_SUBSET_SECRET ) ) {
			$raw = preg_replace( '/\s+/', '', trim( WPFONTS_SUBSET_SECRET ) );
			return ( is_string( $raw ) && strlen( $raw ) >= 8 && strlen( $raw ) <= 256 ) ? $raw : '';
		}
		return '';
	}
}
