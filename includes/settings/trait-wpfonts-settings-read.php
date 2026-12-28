<?php
/**
 * WPFonts Settings defaults, getters, secret key helpers, and view state.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Settings_Read_Trait {

	/**
	 * System font collection codes. Each one can be turned off in settings.
	 *
	 * @return string[]
	 */
	public static function system_codes() {
		return array( 'cn', 'en', 'jp', 'kr' );
	}

	/**
	 * Default public settings. CDN, conditional_load, and precision_subset stay off.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'cdn_enabled'      => 0,
			'region'             => 'cn',
			'follow_wpcy_region' => 0,
			'custom_cdn_host'  => '',
			'subset'           => 'zh-common',
			'project_slug'     => '',
			'family'           => '',
			'key_status'       => '',
			'key_checked'      => 0,
			'css_status'       => '',
			'css_face'         => '',
			'system_cn'        => 1,
			'system_en'        => 1,
			'system_jp'        => 1,
			'system_kr'        => 1,
			'cjk_fallback'     => '',
			'cjk_body'         => '',
			'cjk_heading'      => '',
			'conditional_load'       => 0,
			'precision_subset'       => 0,
			'precision_subset_scope' => 'headings',
			'google_fonts_accel'     => 1,
			'google_fonts_mirror' => 'admincdn',
			'google_fonts_scope'  => 'both',
		);
	}

	/**
	 * Saved public settings, with defaults filled in. Never overwrites saved choices.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$effective                    = class_exists( 'WPFonts_Multisite_Store', false )
			? WPFonts_Multisite_Store::resolve_effective_settings( $saved )
			: array_merge( self::defaults(), $saved );
		$settings                     = $effective;
		$settings['cdn_enabled']      = empty( $settings['cdn_enabled'] ) ? 0 : 1;
		$settings['conditional_load']    = empty( $settings['conditional_load'] ) ? 0 : 1;
		$settings['precision_subset']       = empty( $settings['precision_subset'] ) ? 0 : 1;
		$settings['precision_subset_scope'] = ( isset( $settings['precision_subset_scope'] ) && 'page' === strtolower( trim( (string) $settings['precision_subset_scope'] ) ) ) ? 'page' : 'headings';
		$settings['follow_wpcy_region']  = empty( $settings['follow_wpcy_region'] ) ? 0 : 1;
		$settings['google_fonts_accel']  = empty( $settings['google_fonts_accel'] ) ? 0 : 1;
		$settings['google_fonts_mirror'] = self::clean_google_fonts_mirror( isset( $settings['google_fonts_mirror'] ) ? $settings['google_fonts_mirror'] : 'admincdn' );
		$settings['google_fonts_scope']  = self::clean_google_fonts_scope( isset( $settings['google_fonts_scope'] ) ? $settings['google_fonts_scope'] : 'both' );
		$settings['region']           = WPFonts_Link::region( $settings['region'] );
		$settings['custom_cdn_host']  = WPFonts_Link::clean_custom_host( isset( $settings['custom_cdn_host'] ) ? $settings['custom_cdn_host'] : '' );
		$settings['subset']           = WPFonts_Link::subset( $settings['subset'] );
		$settings['project_slug']     = WPFonts_Link::token( $settings['project_slug'], 64 );
		$settings['family']           = WPFonts_Link::token( $settings['family'], 80 );
		if ( ! in_array( $settings['key_status'], array( '', 'valid', 'invalid', 'unreachable' ), true ) ) {
			$settings['key_status'] = '';
		}
		$settings['key_checked'] = (int) $settings['key_checked'];
		$css_status              = isset( $settings['css_status'] ) ? (string) $settings['css_status'] : '';
		if ( ! in_array( $css_status, array( '', 'ok', 'missing', 'unchecked' ), true ) ) {
			$css_status = '';
		}
		$settings['css_status'] = $css_status;
		$settings['css_face']   = WPFonts_Link::face_name( isset( $settings['css_face'] ) ? $settings['css_face'] : '' );
		foreach ( self::system_codes() as $code ) {
			$key              = 'system_' . $code;
			$settings[ $key ] = empty( $settings[ $key ] ) ? 0 : 1;
		}
		if ( array_key_exists( 'faces', $effective ) ) {
			$settings['faces'] = self::clean_stored_faces( $effective['faces'] );
		} else {
			unset( $settings['faces'] );
		}
		foreach ( array( 'cjk_fallback', 'cjk_body', 'cjk_heading' ) as $key ) {
			$settings[ $key ] = self::clean_cjk_choice( isset( $settings[ $key ] ) ? $settings[ $key ] : '' );
		}
		return $settings;
	}

	/**
	 * Normalize a Google Fonts mirror identifier even when WPFonts_Google_Fonts is not loaded.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $raw Candidate mirror key.
	 * @return string
	 */
	public static function clean_google_fonts_mirror( $raw ) {
		if ( class_exists( 'WPFonts_Google_Fonts', false ) ) {
			return WPFonts_Google_Fonts::clean_mirror( $raw );
		}
		$val = strtolower( trim( (string) $raw ) );
		return in_array( $val, array( 'admincdn', 'wenpai', 'feibisi', 'googleapis_cn' ), true ) ? $val : 'admincdn';
	}

	/**
	 * Normalize a Google Fonts acceleration scope identifier.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $raw Candidate scope key.
	 * @return string
	 */
	public static function clean_google_fonts_scope( $raw ) {
		if ( class_exists( 'WPFonts_Google_Fonts', false ) ) {
			return WPFonts_Google_Fonts::clean_scope( $raw );
		}
		$val = strtolower( trim( (string) $raw ) );
		return in_array( $val, array( 'both', 'frontend', 'admin' ), true ) ? $val : 'both';
	}

	/**
	 * Whether a system collection should be registered. Missing keys stay on.
	 *
	 * @param string $code cn, en, jp, or kr.
	 * @return bool
	 */
	public static function system_enabled( $code ) {
		$code = (string) $code;
		if ( ! in_array( $code, self::system_codes(), true ) ) {
			return false;
		}
		$settings = self::get();
		$key      = 'system_' . $code;
		if ( ! array_key_exists( $key, $settings ) ) {
			return true;
		}
		return ! empty( $settings[ $key ] );
	}

	/**
	 * Saved API key, or empty. Not used on the front.
	 *
	 * @return string
	 */
	public static function api_key() {
		$key   = get_option( self::KEY_OPTION, '' );
		$local = is_string( $key ) ? $key : '';
		return class_exists( 'WPFonts_Multisite_Store', false )
			? WPFonts_Multisite_Store::resolve_secret( self::KEY_OPTION, $local, 'api_key' )
			: $local;
	}

	/**
	 * Whether a key is stored.
	 *
	 * @return bool
	 */
	public static function has_key() {
		return '' !== self::api_key();
	}

	/**
	 * Saved HMAC secret for `/subset/` precision requests, or empty.
	 *
	 * @return string
	 */
	public static function subset_secret() {
		if ( defined( 'WPFONTS_SUBSET_SECRET' ) && is_string( WPFONTS_SUBSET_SECRET ) ) {
			$from_const = self::clean_secret( WPFONTS_SUBSET_SECRET );
			if ( '' !== $from_const ) {
				return $from_const;
			}
		}
		$key   = get_option( self::SUBSET_SECRET_OPTION, '' );
		$local = is_string( $key ) ? self::clean_secret( $key ) : '';
		if ( class_exists( 'WPFonts_Multisite_Store', false ) ) {
			$local = self::clean_secret( WPFonts_Multisite_Store::resolve_secret( self::SUBSET_SECRET_OPTION, $local, 'subset_secret' ) );
		}
		return $local;
	}

	/**
	 * Whether a valid precision-subset HMAC secret is available.
	 *
	 * @return bool
	 */
	public static function has_subset_secret() {
		return '' !== self::subset_secret();
	}

	/**
	 * Short mask for the admin screen. Not reversible to the full key.
	 *
	 * @param string $key API key.
	 * @return string
	 */
	public static function mask( $key ) {
		$key = (string) $key;
		$len = strlen( $key );
		if ( $len < 8 ) {
			return '';
		}
		return substr( $key, 0, 3 ) . '••••••' . substr( $key, -4 );
	}

	/**
	 * Keep a single-line secret, or return empty when it cannot be stored.
	 *
	 * @param mixed $raw Submitted key.
	 * @return string
	 */
	public static function clean_secret( $raw ) {
		$raw = trim( (string) $raw );
		$raw = preg_replace( '/\s+/', '', $raw );
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$len = strlen( $raw );
		if ( $len < 8 || $len > 256 ) {
			return '';
		}
		if ( ! preg_match( '/^[A-Za-z0-9._~+\/=-]+$/', $raw ) ) {
			return '';
		}
		return $raw;
	}

	/**
	 * Register the public option. The key option is written directly.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'wpfonts',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize a settings form or an internal write.
	 *
	 * @param mixed $input Submitted or internally written value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}
		if ( self::$writing ) {
			return self::sanitize_internal( $input );
		}
		return self::sanitize_form( $input );
	}

	/**
	 * Save a public row from our own code, including a freshly checked status.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	public static function write( array $settings ) {
		self::$writing = true;
		update_option( self::OPTION, $settings );
		self::$writing = false;
	}

	/**
	 * Run a health check and store the status. Does nothing when no key is saved.
	 *
	 * @return string valid|invalid|unreachable|''
	 */
	public static function recheck() {
		$settings = self::get();
		$key      = self::api_key();
		if ( '' === $key ) {
			$settings['key_status']  = '';
			$settings['key_checked'] = 0;
			self::write( $settings );
			return '';
		}
		$status                  = WPFonts_Health::query( $key );
		$settings['key_status']  = $status;
		$settings['key_checked'] = time();
		$settings                = self::refresh_css( $settings );
		self::write( $settings );
		return $status;
	}

	/**
	 * Screen state for the admin pages.
	 *
	 * @param array $settings Public settings.
	 * @param bool  $has_key  Whether an API key is stored.
	 * @return string empty|nokey|unchecked|invalid|unreachable|incomplete|css_missing|ok
	 */
	public static function view_state( array $settings, $has_key ) {
		if ( empty( $settings['cdn_enabled'] ) ) {
			return 'empty';
		}
		if ( ! WPFonts_Link::has_target( $settings ) && array() === self::confirmed_faces( $settings ) ) {
			return 'incomplete';
		}
		if ( isset( $settings['css_status'] ) && 'missing' === $settings['css_status'] ) {
			return 'css_missing';
		}
		if ( ! $has_key ) {
			return 'nokey';
		}
		$status = isset( $settings['key_status'] ) ? (string) $settings['key_status'] : '';
		if ( 'invalid' === $status ) {
			return 'invalid';
		}
		if ( 'unreachable' === $status ) {
			return 'unreachable';
		}
		if ( '' === $status ) {
			return 'unchecked';
		}
		return 'ok';
	}
}
