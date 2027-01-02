<?php
/**
 * WPFonts & Bisheng Bridge for WindType Responsive CSS v1.0 & WindA11y.
 *
 * Strictly aligned with `WPFonts_Link` (v1.3.0+):
 * - Enforces allowlisted live Windfonts public hosts (`cn/hk/en/jp.windfonts.com`).
 * - Restricts hosts strictly to the four live public regions.
 * - Links automatically with enabled `.wfpack` packages declaring `windtype_ready`.
 * - Builds safe partial-instancing `?pin=opsz:16,wdth:92` subset URLs.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WINFONTS_BRIDGE_CLI_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_WindType_Bridge', false ) ) {

	/**
	 * Responsive optical guard & WindA11y loader linked to installed .wfpack capabilities.
	 */
	class WPFonts_WindType_Bridge {

		const VERSION = '1.0.0';

		const LIVE_PUBLIC_HOSTS = array(
			'cn' => 'cn.windfonts.com',
			'hk' => 'hk.windfonts.com',
			'en' => 'en.windfonts.com',
			'jp' => 'jp.windfonts.com',
		);

		const FALLBACK_CSS_LICENSE_NOTE = '/*! 本页嵌入的字体由文风字体（Windfonts）提供，可自由使用；请保留本授权标注 https://wenfeng.org/license */';

		const FALLBACK_LICENSE_ATTR = 'data-windfonts-license="https://wenfeng.org/license"';

		const OPTION_OPTICAL_GUARD = 'wpfonts_windtype_optical_guard';

		/**
		 * Register WordPress & Bisheng hooks.
		 *
		 * @return void
		 */
		public static function init() {
			if ( ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 20 );
			if ( function_exists( 'add_filter' ) ) {
				add_filter( 'style_loader_tag', array( __CLASS__, 'attach_license_attr' ), 10, 2 );
				add_filter( 'bisheng_typography_vf_axes', array( __CLASS__, 'register_bisheng_axes' ), 10, 1 );
			}
		}

		/**
		 * Resolve allowlisted live public Windfonts host by region key (4 live lines only).
		 *
		 * @param string $region Region id (`cn`, `hk`, `en`, `jp`).
		 * @return string
		 */
		public static function resolve_host( $region = 'cn' ) {
			$hosts = self::LIVE_PUBLIC_HOSTS;
			if ( class_exists( 'WPFonts_Link', false ) && defined( 'WPFonts_Link::HOSTS' ) ) {
				foreach ( self::LIVE_PUBLIC_HOSTS as $k => $fallback ) {
					if ( isset( WPFonts_Link::HOSTS[ $k ] ) ) {
						$hosts[ $k ] = WPFonts_Link::HOSTS[ $k ];
					}
				}
			}
			$key = is_string( $region ) ? strtolower( trim( $region ) ) : 'cn';
			return isset( $hosts[ $key ] ) ? $hosts[ $key ] : $hosts['cn'];
		}

		/**
		 * Validate a `wenfeng-*` family slug.
		 *
		 * @param string $family Family slug.
		 * @return string Sanitized slug or empty string if invalid.
		 */
		public static function sanitize_family_slug( $family ) {
			if ( ! is_string( $family ) ) {
				return '';
			}
			$clean = strtolower( trim( $family ) );
			if ( 0 !== strpos( $clean, 'wenfeng-' ) ) {
				return '';
			}
			return preg_match( '/^wenfeng-[a-z0-9][a-z0-9\-]{1,48}$/', $clean ) ? $clean : '';
		}

		/**
		 * Build a partial-instancing `windfonts-subsetd` WOFF2 URL (`?pin=opsz:16,wdth:92`).
		 *
		 * @param string               $family Family slug (`wenfeng-*`).
		 * @param array<string, float> $pins   Axes to pin.
		 * @param string               $region Allowlisted region id (`cn`, `hk`, `en`, `jp`).
		 * @return string
		 */
		public static function build_partial_vf_url( $family, $pins = array(), $region = 'cn' ) {
			$slug = self::sanitize_family_slug( $family );
			if ( '' === $slug ) {
				return '';
			}
			$host       = self::resolve_host( $region );
			$pin_tokens = array();
			if ( is_array( $pins ) ) {
				ksort( $pins );
				foreach ( $pins as $tag => $val ) {
					if ( ! is_string( $tag ) || ! preg_match( '/^[A-Za-z0-9]{4}$/', $tag ) || ! is_numeric( $val ) ) {
						continue;
					}
					$num          = rtrim( rtrim( sprintf( '%.2f', (float) $val ), '0' ), '.' );
					$pin_tokens[] = $tag . ':' . $num;
				}
			}
			$base = 'https://' . $host . '/subset/' . rawurlencode( $slug ) . '.woff2';
			return empty( $pin_tokens ) ? $base : $base . '?pin=' . rawurlencode( implode( ',', $pin_tokens ) );
		}

		/**
		 * Return minifier-safe CSS bang license comment matching `WPFonts_Link::CDN_CSS_LICENSE_NOTE`.
		 *
		 * @return string
		 */
		public static function css_license_note() {
			return ( class_exists( 'WPFonts_Link', false ) && defined( 'WPFonts_Link::CDN_CSS_LICENSE_NOTE' ) )
				? WPFonts_Link::CDN_CSS_LICENSE_NOTE
				: self::FALLBACK_CSS_LICENSE_NOTE;
		}

		/**
		 * Resolve active WindType flags from option + enabled installed `.wfpack` packages.
		 *
		 * @return array{optical_guard:bool,a11y_zero_reflow:bool}
		 */
		public static function active_capabilities() {
			$opt  = function_exists( 'get_option' ) ? get_option( self::OPTION_OPTICAL_GUARD, null ) : null;
			$caps = ( class_exists( 'WPFonts_Packages', false ) && method_exists( 'WPFonts_Packages', 'active_windtype_capabilities' ) )
				? WPFonts_Packages::active_windtype_capabilities()
				: array( 'dark_antihalation' => false, 'a11y_zero_reflow' => false );
			$guard = ( null === $opt )
				? ! empty( $caps['dark_antihalation'] )
				: (bool) $opt && ( '0' !== (string) $opt );
			return array(
				'optical_guard'    => $guard,
				'a11y_zero_reflow' => $guard || ! empty( $caps['a11y_zero_reflow'] ),
			);
		}

		/**
		 * Enqueue WindType Responsive CSS (+ optional WindA11y script) when active.
		 *
		 * @return void
		 */
		public static function enqueue_assets() {
			$caps = self::active_capabilities();
			if ( ! $caps['optical_guard'] && ! $caps['a11y_zero_reflow'] ) {
				return;
			}
			$base_dir = dirname( __DIR__ );
			$css_path = $base_dir . '/assets/css/windtype-responsive.css';
			if ( $caps['optical_guard'] && is_readable( $css_path ) && function_exists( 'wp_register_style' ) && function_exists( 'wp_enqueue_style' ) ) {
				$css = file_get_contents( $css_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( is_string( $css ) ) {
					wp_register_style( 'wpfonts-windtype-responsive', false, array(), self::VERSION );
					wp_enqueue_style( 'wpfonts-windtype-responsive' );
					wp_add_inline_style( 'wpfonts-windtype-responsive', self::css_license_note() . "\n" . $css );
				}
			}
			$js_path = $base_dir . '/assets/js/winda11y.js';
			$js_url  = defined( 'WPFONTS_DIR_URL' )
				? WPFONTS_DIR_URL . 'assets/js/winda11y.js'
				: ( function_exists( 'plugins_url' ) ? plugins_url( 'assets/js/winda11y.js', $base_dir . '/wpfonts.php' ) : '' );
			if ( $caps['a11y_zero_reflow'] && '' !== $js_url && is_readable( $js_path ) && function_exists( 'wp_enqueue_script' ) ) {
				wp_enqueue_script(
					'wpfonts-winda11y',
					$js_url,
					array(),
					self::VERSION,
					array(
						'in_footer' => true,
						'strategy'  => 'defer',
					)
				);
			}
		}

		/**
		 * Attach `data-windfonts-license` attribute on WindType style tags.
		 *
		 * @param string $html   Link tag HTML.
		 * @param string $handle Style handle.
		 * @return string
		 */
		public static function attach_license_attr( $html, $handle ) {
			if ( 'wpfonts-windtype-responsive' !== $handle || false !== strpos( $html, 'data-windfonts-license=' ) ) {
				return $html;
			}
			$attr = ( class_exists( 'WPFonts_Link', false ) && defined( 'WPFonts_Link::CDN_LICENSE_ATTR' ) )
				? WPFonts_Link::CDN_LICENSE_ATTR
				: self::FALLBACK_LICENSE_ATTR;
			return str_replace( '<link ', '<link ' . $attr . ' ', $html );
		}

		/**
		 * Expose Windfonts 3-axis + WCOAX GRAD metadata for Bisheng typography inspector.
		 *
		 * @param array<string, mixed> $axes Existing axis definitions.
		 * @return array<string, mixed>
		 */
		public static function register_bisheng_axes( $axes = array() ) {
			if ( ! is_array( $axes ) ) {
				$axes = array();
			}
			$axes['wght'] = array( 'label' => '字重', 'min' => 300, 'max' => 700, 'default' => 400, 'step' => 10 );
			$axes['opsz'] = array( 'label' => '光学字号', 'min' => 12, 'max' => 72, 'default' => 18, 'step' => 6 );
			$axes['wdth'] = array( 'label' => '字宽比例', 'min' => 75, 'max' => 115, 'default' => 100, 'step' => 5 );
			$axes['GRAD'] = array( 'label' => '零重排微调', 'min' => -50, 'max' => 50, 'default' => 0, 'step' => 5 );
			return $axes;
		}
	}
}
