<?php
/**
 * WPFonts Settings defaults, getters, API key helpers, and view state.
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
	 * Default public settings. CDN is off. System collections stay on.
	 *
	 * `faces` is absent until a save writes it. An rc.6 row is still one
	 * family, css_status, and css_face.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'cdn_enabled'  => 0,
			'region'       => 'cn',
			'subset'       => 'zh-common',
			'project_slug' => '',
			'family'       => '',
			'key_status'   => '',
			'key_checked'  => 0,
			'css_status'   => '',
			'css_face'     => '',
			'system_cn'    => 1,
			'system_en'    => 1,
			'system_jp'    => 1,
			'system_kr'    => 1,
			'cjk_fallback' => '',
			'cjk_body'     => '',
			'cjk_heading'  => '',
		);
	}

	/**
	 * Saved public settings, with defaults filled in.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$settings                 = array_merge( self::defaults(), $saved );
		$settings['cdn_enabled']  = empty( $settings['cdn_enabled'] ) ? 0 : 1;
		$settings['region']       = WPFonts_Link::region( $settings['region'] );
		$settings['subset']       = WPFonts_Link::subset( $settings['subset'] );
		$settings['project_slug'] = WPFonts_Link::token( $settings['project_slug'], 64 );
		$settings['family']       = WPFonts_Link::token( $settings['family'], 80 );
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
		if ( array_key_exists( 'faces', $saved ) ) {
			$settings['faces'] = self::clean_stored_faces( $saved['faces'] );
		} else {
			unset( $settings['faces'] );
		}
		foreach ( array( 'cjk_fallback', 'cjk_body', 'cjk_heading' ) as $key ) {
			$settings[ $key ] = self::clean_cjk_choice( isset( $settings[ $key ] ) ? $settings[ $key ] : '' );
		}
		return $settings;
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
	 * Stored cloud faces, including a single rc.6 face when `faces` was never written.
	 *
	 * An empty `faces` array is explicit: the legacy family is not put back.
	 * Rows without a CSS face are kept so a selection survives until a probe.
	 *
	 * @param array $settings Public settings.
	 * @return array<int,array{family:string,name:string,css_face:string,subset:string}>
	 */
	public static function saved_faces( array $settings ) {
		if ( array_key_exists( 'faces', $settings ) ) {
			return self::clean_stored_faces( $settings['faces'] );
		}
		$legacy = self::legacy_face( $settings );
		return ( null === $legacy ) ? array() : array( $legacy );
	}

	/**
	 * Faces that may be listed and loaded.
	 *
	 * When cdn_enabled is missing, that gate is skipped so a partial row
	 * from rc.6 still counts. CDN stylesheets are public; the API key is
	 * not required for the front end.
	 *
	 * @param array $settings Public settings.
	 * @return array<int,array{family:string,name:string,css_face:string,subset:string}>
	 */
	public static function confirmed_faces( array $settings ) {
		if ( array_key_exists( 'cdn_enabled', $settings ) && empty( $settings['cdn_enabled'] ) ) {
			return array();
		}
		$out = array();
		foreach ( self::saved_faces( $settings ) as $face ) {
			if ( '' !== $face['css_face'] ) {
				$out[] = $face;
			}
		}
		return $out;
	}

	/**
	 * Stable signature for Global Styles. Order does not matter.
	 *
	 * @param mixed $settings Settings row.
	 * @return string
	 */
	public static function faces_signature( $settings ) {
		if ( ! is_array( $settings ) || ! array_key_exists( 'faces', $settings ) ) {
			return '';
		}
		$parts = array();
		foreach ( self::clean_stored_faces( $settings['faces'] ) as $face ) {
			$parts[] = $face['family'] . '|' . $face['css_face'] . '|' . $face['subset'];
		}
		sort( $parts );
		return implode( "\n", $parts );
	}

	/**
	 * One stored face, or null when the family is not wenfeng-*.
	 *
	 * @param mixed $row         Raw row.
	 * @param bool  $require_css True when a CSS face is required.
	 * @return array{family:string,name:string,css_face:string,subset:string}|null
	 */
	public static function normalize_face( $row, $require_css = false ) {
		if ( ! is_array( $row ) || ! class_exists( 'WPFonts_Link', false ) ) {
			return null;
		}
		$family = WPFonts_Link::token( isset( $row['family'] ) ? $row['family'] : '', 80 );
		if ( '' === $family || 0 !== strpos( $family, 'wenfeng-' ) ) {
			return null;
		}
		$css = WPFonts_Link::face_name( isset( $row['css_face'] ) ? $row['css_face'] : '' );
		if ( $require_css && '' === $css ) {
			return null;
		}
		$name = isset( $row['name'] ) ? (string) $row['name'] : '';
		$name = preg_replace( '/[\x00-\x1F\x7F<>]/', '', $name );
		if ( ! is_string( $name ) ) {
			$name = '';
		}
		$name = trim( $name );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 80 );
		} elseif ( strlen( $name ) > 80 ) {
			$name = substr( $name, 0, 80 );
		}
		$subset = isset( $row['subset'] ) ? $row['subset'] : 'zh-common';
		return array(
			'family'   => $family,
			'name'     => $name,
			'css_face' => $css,
			'subset'   => WPFonts_Link::subset( $subset ),
		);
	}

	/**
	 * Saved API key, or empty. Not used on the front.
	 *
	 * @return string
	 */
	public static function api_key() {
		$key = get_option( self::KEY_OPTION, '' );
		return is_string( $key ) ? $key : '';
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
		// CDN stylesheets are public: a missing or unchecked key never blocks
		// the front end. Key states only change admin messaging below.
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
