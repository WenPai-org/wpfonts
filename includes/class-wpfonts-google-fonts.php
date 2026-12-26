<?php
/**
 * Domestic mirror acceleration for Google Fonts loaded by third-party themes and plugins.
 *
 * Rewrites `fonts.googleapis.com` and `fonts.gstatic.com` across `style_loader_src`,
 * `wp_resource_hints`, and safe HTML output buffering (`<link>` tags and inline
 * `<style>` `@import` / `url()` declarations), while honoring `WENPAI_OFFLINE_MODE`
 * and `WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' )`.
 *
 * @package WPFonts
 * @since   1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'WPFonts_Google_Fonts', false ) ) {
	return;
}

/**
 * Rewrites Google Fonts stylesheet and font binary hosts to domestic WindFonts mirrors.
 *
 * @since 1.3.0
 */
class WPFonts_Google_Fonts {

	/**
	 * Supported mirror nodes keyed by setting value.
	 *
	 * @since 1.3.0
	 * @var array<string, array{css:string, gstatic:string}>
	 */
	const MIRRORS = array(
		'admincdn'      => array(
			'css'     => 'googlefonts.admincdn.com',
			'gstatic' => 'gstatic.admincdn.com',
		),
		'wenpai'        => array(
			'css'     => 'googlefonts.wenpai.com.cn',
			'gstatic' => 'gstatic.wenpai.com.cn',
		),
		'feibisi'       => array(
			'css'     => 'googlefonts.feibisi.com.cn',
			'gstatic' => 'gstatic.feibisi.com.cn',
		),
		'googleapis_cn' => array(
			'css'     => 'fonts.googleapis.cn',
			'gstatic' => 'fonts.gstatic.cn',
		),
	);

	/**
	 * Supported runtime scopes.
	 *
	 * @since 1.3.0
	 * @var string[]
	 */
	const SCOPES = array( 'both', 'frontend', 'admin' );

	/**
	 * Non-HTML admin endpoints that must skip output buffering.
	 *
	 * @since 1.3.0
	 * @var string[]
	 */
	const SKIP_ADMIN_PAGES = array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php', 'load-styles.php', 'load-scripts.php', 'options.php', 'update.php' );

	/**
	 * Tracks whether output buffering has already started in this request.
	 *
	 * @since 1.3.0
	 * @var bool
	 */
	private static $buffering = false;

	/**
	 * Register runtime WordPress hooks for Google Fonts mirror rewriting.
	 *
	 * @since 1.3.0
	 * @return void
	 */
	public static function init() {
		if ( ! function_exists( 'add_filter' ) || ! function_exists( 'add_action' ) ) {
			return;
		}
		add_filter( 'style_loader_src', array( __CLASS__, 'filter_style_src' ), 999, 2 );
		add_filter( 'wp_resource_hints', array( __CLASS__, 'filter_resource_hints' ), 999, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_start_buffer' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_start_buffer' ), 1 );
	}

	/**
	 * Reset internal buffering flag (used in unit tests).
	 *
	 * @since 1.3.0
	 * @return void
	 */
	public static function reset() {
		self::$buffering = false;
	}

	/**
	 * Sanitize a mirror key to one of MIRRORS.
	 *
	 * @since 1.3.0
	 * @param mixed $raw Candidate mirror identifier.
	 * @return string
	 */
	public static function clean_mirror( $raw ) {
		$val = strtolower( trim( (string) $raw ) );
		return isset( self::MIRRORS[ $val ] ) ? $val : 'admincdn';
	}

	/**
	 * Sanitize a scope key to both, frontend, or admin.
	 *
	 * @since 1.3.0
	 * @param mixed $raw Candidate scope identifier.
	 * @return string
	 */
	public static function clean_scope( $raw ) {
		$val = strtolower( trim( (string) $raw ) );
		return in_array( $val, self::SCOPES, true ) ? $val : 'both';
	}

	/**
	 * Resolve the active Google Fonts CSS mirror hostname.
	 *
	 * @since 1.3.0
	 * @param string|null $mirror_id Optional mirror identifier override.
	 * @return string
	 */
	public static function mirror_host( $mirror_id = null ) {
		return self::resolve_host( 'css', $mirror_id );
	}

	/**
	 * Resolve the matching gstatic binary mirror hostname.
	 *
	 * @since 1.3.0
	 * @param string|null $mirror_id Optional mirror identifier override.
	 * @return string
	 */
	public static function gstatic_host( $mirror_id = null ) {
		return self::resolve_host( 'gstatic', $mirror_id );
	}

	/**
	 * Localized mirror dropdown choices for WPFonts_Schema and admin views.
	 *
	 * @since 1.3.0
	 * @return array<string, string>
	 */
	public static function mirror_choices() {
		$label = function_exists( '__' ) ? __( 'googlefonts.admincdn.com（推荐 · AdminCDN 国内节点）', 'wpfonts' ) : 'googlefonts.admincdn.com（推荐 · AdminCDN 国内节点）';
		return array(
			'admincdn'      => $label,
			'wenpai'        => 'googlefonts.wenpai.com.cn',
			'feibisi'       => 'googlefonts.feibisi.com.cn',
			'googleapis_cn' => 'fonts.googleapis.cn',
		);
	}

	/**
	 * Localized scope dropdown choices for WPFonts_Schema and admin views.
	 *
	 * @since 1.3.0
	 * @return array<string, string>
	 */
	public static function scope_choices() {
		$has_i18n = function_exists( '__' );
		return array(
			'both'     => $has_i18n ? __( '前后台均加速', 'wpfonts' ) : '前后台均加速',
			'frontend' => $has_i18n ? __( '仅前台', 'wpfonts' ) : '仅前台',
			'admin'    => $has_i18n ? __( '仅后台', 'wpfonts' ) : '仅后台',
		);
	}

	/**
	 * Human-readable label for a scope value.
	 *
	 * @since 1.3.0
	 * @param string $scope Scope identifier.
	 * @return string
	 */
	public static function scope_label( $scope ) {
		$choices = self::scope_choices();
		$clean   = self::clean_scope( $scope );
		return isset( $choices[ $clean ] ) ? $choices[ $clean ] : $clean;
	}

	/**
	 * Whether offline mode or ecosystem governance blocks cloud acceleration.
	 *
	 * @since 1.3.0
	 * @return bool
	 */
	public static function is_offline() {
		if ( ( defined( 'WENPAI_OFFLINE_MODE' ) && WENPAI_OFFLINE_MODE ) || ( defined( 'WPFONTS_OFFLINE_MODE' ) && WPFONTS_OFFLINE_MODE ) ) {
			return true;
		}
		return class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' );
	}

	/**
	 * Whether Google Fonts mirror acceleration is currently active.
	 *
	 * @since 1.3.0
	 * @param array|null $settings Optional public settings row.
	 * @return bool
	 */
	public static function is_enabled( $settings = null ) {
		$row = is_array( $settings ) ? $settings : self::read_settings();
		if ( ( array_key_exists( 'google_fonts_accel', $row ) && empty( $row['google_fonts_accel'] ) ) || self::is_offline() ) {
			return false;
		}
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'wpfonts_google_fonts_accel_active', true, $row );
		}
		return true;
	}

	/**
	 * Whether the configured scope matches the current request context.
	 *
	 * @since 1.3.0
	 * @param string|null $scope    Optional scope override.
	 * @param bool|null   $is_admin Optional admin context override.
	 * @return bool
	 */
	public static function scope_matches( $scope = null, $is_admin = null ) {
		if ( null === $scope ) {
			$settings = self::read_settings();
			$scope    = isset( $settings['google_fonts_scope'] ) ? $settings['google_fonts_scope'] : 'both';
		}
		$clean = self::clean_scope( $scope );
		if ( 'both' === $clean ) {
			return true;
		}
		$admin = ( null === $is_admin ) ? ( function_exists( 'is_admin' ) && is_admin() ) : (bool) $is_admin;
		return 'admin' === $clean ? $admin : ! $admin;
	}

	/**
	 * Whether acceleration should run for the current request.
	 *
	 * @since 1.3.0
	 * @param array|null $settings Optional settings override.
	 * @param bool|null  $is_admin Optional admin context override.
	 * @return bool
	 */
	public static function is_active_for_request( $settings = null, $is_admin = null ) {
		$row = is_array( $settings ) ? $settings : self::read_settings();
		if ( ! self::is_enabled( $row ) ) {
			return false;
		}
		$scope = isset( $row['google_fonts_scope'] ) ? $row['google_fonts_scope'] : 'both';
		return self::scope_matches( $scope, $is_admin );
	}

	/**
	 * Rewrite `fonts.googleapis.com` and `fonts.gstatic.com` at strict host boundaries.
	 *
	 * @since 1.3.0
	 * @param string      $url       Candidate URL or tag markup.
	 * @param string|null $mirror_id Optional mirror identifier override.
	 * @return string
	 */
	public static function rewrite_url( $url, $mirror_id = null ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return (string) $url;
		}
		$out = $url;
		if ( false !== stripos( $out, 'fonts.googleapis.com' ) ) {
			$replaced = preg_replace( '#(?<=//)fonts\.googleapis\.com(?=[/:?"\'\s)]|$)#i', self::mirror_host( $mirror_id ), $out );
			if ( is_string( $replaced ) ) {
				$out = $replaced;
			}
		}
		if ( false !== stripos( $out, 'fonts.gstatic.com' ) ) {
			$replaced = preg_replace( '#(?<=//)fonts\.gstatic\.com(?=[/:?"\'\s)]|$)#i', self::gstatic_host( $mirror_id ), $out );
			if ( is_string( $replaced ) ) {
				$out = $replaced;
			}
		}
		return $out;
	}

	/**
	 * Filter callback for `style_loader_src` (priority 999).
	 *
	 * @since 1.3.0
	 * @param string $src    Enqueued stylesheet URL.
	 * @param string $handle Stylesheet handle.
	 * @return string
	 */
	public static function filter_style_src( $src, $handle = '' ) {
		unset( $handle );
		if ( ! is_string( $src ) || '' === $src || ! self::is_active_for_request() ) {
			return $src;
		}
		return self::rewrite_url( $src );
	}

	/**
	 * Filter callback for `wp_resource_hints` (priority 999).
	 *
	 * @since 1.3.0
	 * @param array  $urls          Registered hint entries.
	 * @param string $relation_type Hint relation (`preconnect`, `dns-prefetch`, etc.).
	 * @return array
	 */
	public static function filter_resource_hints( $urls, $relation_type = '' ) {
		unset( $relation_type );
		if ( ! is_array( $urls ) || array() === $urls || ! self::is_active_for_request() ) {
			return $urls;
		}
		$out  = array();
		$seen = array();
		foreach ( $urls as $entry ) {
			if ( is_string( $entry ) ) {
				$rewritten = self::rewrite_hint_value( $entry );
				$key       = 's:' . strtolower( $rewritten );
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$out[]        = $rewritten;
				}
			} elseif ( is_array( $entry ) && isset( $entry['href'] ) && is_string( $entry['href'] ) ) {
				$entry['href'] = self::rewrite_hint_value( $entry['href'] );
				$has_cors      = array_key_exists( 'crossorigin', $entry ) || in_array( 'crossorigin', $entry, true );
				$key           = 'a:' . strtolower( $entry['href'] ) . ':' . ( $has_cors ? '1' : '0' );
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$out[]        = $entry;
				}
			} else {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Start output buffering on HTML responses when acceleration is active.
	 *
	 * @since 1.3.0
	 * @return void
	 */
	public static function maybe_start_buffer() {
		if ( self::$buffering || ! self::is_active_for_request() || ! self::should_buffer() ) {
			return;
		}
		self::$buffering = true;
		ob_start( array( __CLASS__, 'buffer_callback' ) );
	}

	/**
	 * Dedicated `ob_start()` callback ignoring PHP's `$phase` bitmask argument.
	 *
	 * @since 1.3.0
	 * @param string $html Buffered response body.
	 * @return string
	 */
	public static function buffer_callback( $html ) {
		return self::rewrite_html( $html, null );
	}

	/**
	 * Determine whether the current request is safe for HTML output buffering.
	 *
	 * @since 1.3.0
	 * @param bool|null $is_admin Optional admin context override.
	 * @return bool
	 */
	public static function should_buffer( $is_admin = null ) {
		foreach ( array( 'REST_REQUEST', 'XMLRPC_REQUEST', 'WP_CLI' ) as $const ) {
			if ( defined( $const ) && constant( $const ) ) {
				return false;
			}
		}
		foreach ( array( 'wp_doing_ajax', 'wp_doing_cron', 'wp_is_json_request', 'is_feed', 'is_embed', 'is_robots', 'is_trackback' ) as $fn ) {
			if ( function_exists( $fn ) && $fn() ) {
				return false;
			}
		}
		$admin = ( null === $is_admin ) ? ( function_exists( 'is_admin' ) && is_admin() ) : (bool) $is_admin;
		return ! ( $admin && isset( $GLOBALS['pagenow'] ) && in_array( (string) $GLOBALS['pagenow'], self::SKIP_ADMIN_PAGES, true ) );
	}

	/**
	 * Rewrite Google Fonts `<link>` tags and inline `<style>` rules in HTML output.
	 *
	 * @since 1.3.0
	 * @param string      $html      Buffered response body.
	 * @param string|null $mirror_id Optional mirror identifier override.
	 * @return string
	 */
	public static function rewrite_html( $html, $mirror_id = null ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return (string) $html;
		}
		if ( false === stripos( $html, 'fonts.googleapis.com' ) && false === stripos( $html, 'fonts.gstatic.com' ) ) {
			return $html;
		}
		if ( ! self::is_html_response( $html ) ) {
			return $html;
		}
		$override = ( is_string( $mirror_id ) && '' !== $mirror_id ) ? $mirror_id : null;
		if ( null === $override && ! self::is_enabled() ) {
			return $html;
		}
		$cb  = static function ( $matches ) use ( $override ) {
			return self::rewrite_url( $matches[0], $override );
		};
		$out = preg_replace_callback( '/<link\b[^>]*>/i', $cb, $html );
		if ( is_string( $out ) ) {
			$html = $out;
		}
		$out = preg_replace_callback( '/<style\b[^>]*>.*?<\/style>/is', $cb, $html );
		return is_string( $out ) ? $out : $html;
	}

	/**
	 * Resolve css or gstatic host from MIRRORS.
	 *
	 * @since 1.3.0
	 * @param string      $kind      Host slot (`css` or `gstatic`).
	 * @param string|null $mirror_id Optional mirror identifier override.
	 * @return string
	 */
	private static function resolve_host( $kind, $mirror_id = null ) {
		if ( null === $mirror_id ) {
			$settings  = self::read_settings();
			$mirror_id = isset( $settings['google_fonts_mirror'] ) ? $settings['google_fonts_mirror'] : 'admincdn';
		}
		return self::MIRRORS[ self::clean_mirror( $mirror_id ) ][ $kind ];
	}

	/**
	 * Rewrite a resource hint value, including bare hostnames passed to `dns-prefetch`.
	 *
	 * @since 1.3.0
	 * @param string $value Hint URL or bare hostname.
	 * @return string
	 */
	private static function rewrite_hint_value( $value ) {
		$lower = strtolower( trim( $value ) );
		if ( 'fonts.googleapis.com' === $lower ) {
			return self::mirror_host();
		}
		if ( 'fonts.gstatic.com' === $lower ) {
			return self::gstatic_host();
		}
		return self::rewrite_url( $value );
	}

	/**
	 * Verify that the buffered payload is HTML rather than JSON, XML, or binary output.
	 *
	 * @since 1.3.0
	 * @param string $body Buffered payload.
	 * @return bool
	 */
	private static function is_html_response( $body ) {
		$lead = ltrim( $body );
		if ( '' === $lead || '{' === $lead[0] || '[' === $lead[0] ) {
			return false;
		}
		if ( function_exists( 'headers_list' ) ) {
			foreach ( headers_list() as $header ) {
				if ( 0 === stripos( $header, 'Content-Type:' ) ) {
					$type = strtolower( trim( substr( $header, 13 ) ) );
					if ( false === strpos( $type, 'text/html' ) && false === strpos( $type, 'application/xhtml+xml' ) ) {
						return false;
					}
				}
			}
		}
		return true;
	}

	/**
	 * Read current WPFonts public settings safely even in minimal test bootstraps.
	 *
	 * @since 1.3.0
	 * @return array<string, mixed>
	 */
	private static function read_settings() {
		return ( class_exists( 'WPFonts_Settings', false ) && method_exists( 'WPFonts_Settings', 'get' ) )
			? WPFonts_Settings::get()
			: array();
	}
}
