<?php
/**
 * WPFonts Settings form sanitization and CSS refresh.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Settings_Sanitize_Trait {

	/**
	 * Check the saved stylesheet once. A miss is stored. A timeout keeps an
	 * earlier confirmation when the address did not change.
	 *
	 * @param array $settings Public settings. May include a previous css_status.
	 * @return array
	 */
	public static function refresh_css( array $settings ) {
		$had_faces = array_key_exists( 'faces', $settings );
		$faces     = ( $had_faces && is_array( $settings['faces'] ) ) ? $settings['faces'] : null;
		$settings  = array_merge( self::defaults(), $settings );
		if ( null === $faces ) {
			unset( $settings['faces'] );
		} else {
			$settings['faces'] = $faces;
		}
		$can_probe = ! empty( $settings['cdn_enabled'] );
		if ( ! $can_probe ) {
			$settings['css_status'] = '';
			$settings['css_face']   = '';
			return $settings;
		}
		if ( array_key_exists( 'faces', $settings ) ) {
			$settings['faces'] = self::probe_face_list( $settings );
		}
		if ( ! WPFonts_Link::has_target( $settings ) ) {
			$settings['css_status'] = '';
			$settings['css_face']   = '';
			return $settings;
		}
		$previous_status = (string) $settings['css_status'];
		$previous_face   = (string) $settings['css_face'];
		$probe           = WPFonts_Link::probe_stylesheet( $settings );
		if ( 'unchecked' === $probe['status'] && 'ok' === $previous_status && '' !== $previous_face ) {
			$settings['css_status'] = 'ok';
			$settings['css_face']   = WPFonts_Link::face_name( $previous_face );
			return $settings;
		}
		$settings['css_status'] = $probe['status'];
		$settings['css_face']   = $probe['face'];
		return $settings;
	}

	/**
	 * Normalize an internal write. Still drops anything that is not our shape.
	 *
	 * @param array $input Internal row.
	 * @return array
	 */
	private static function sanitize_internal( array $input ) {
		$settings                     = self::defaults();
		$settings['cdn_enabled']      = ( isset( $input['cdn_enabled'] ) && '1' === (string) $input['cdn_enabled'] ) ? 1 : 0;
		$settings['conditional_load']    = empty( $input['conditional_load'] ) ? 0 : 1;
		$settings['precision_subset']       = empty( $input['precision_subset'] ) ? 0 : 1;
		$settings['precision_subset_scope'] = ( isset( $input['precision_subset_scope'] ) && 'page' === strtolower( trim( (string) $input['precision_subset_scope'] ) ) ) ? 'page' : 'headings';
		$settings['follow_wpcy_region']  = empty( $input['follow_wpcy_region'] ) ? 0 : 1;
		$settings['google_fonts_accel']  = array_key_exists( 'google_fonts_accel', $input ) ? ( empty( $input['google_fonts_accel'] ) ? 0 : 1 ) : 1;
		$settings['google_fonts_mirror'] = self::clean_google_fonts_mirror( isset( $input['google_fonts_mirror'] ) ? $input['google_fonts_mirror'] : 'admincdn' );
		$settings['google_fonts_scope']  = self::clean_google_fonts_scope( isset( $input['google_fonts_scope'] ) ? $input['google_fonts_scope'] : 'both' );
		$settings['region']           = WPFonts_Link::region( isset( $input['region'] ) ? $input['region'] : 'cn' );
		$settings['custom_cdn_host']  = WPFonts_Link::clean_custom_host( isset( $input['custom_cdn_host'] ) ? $input['custom_cdn_host'] : '' );
		$settings['subset']           = WPFonts_Link::subset( isset( $input['subset'] ) ? $input['subset'] : 'zh-common' );
		$settings['project_slug']     = WPFonts_Link::token( isset( $input['project_slug'] ) ? $input['project_slug'] : '', 64 );
		$settings['family']           = WPFonts_Link::token( isset( $input['family'] ) ? $input['family'] : '', 80 );
		$status                       = isset( $input['key_status'] ) ? (string) $input['key_status'] : '';
		$settings['key_status']       = in_array( $status, array( '', 'valid', 'invalid', 'unreachable' ), true ) ? $status : '';
		$settings['key_checked']      = isset( $input['key_checked'] ) ? (int) $input['key_checked'] : 0;
		$css_status                   = isset( $input['css_status'] ) ? (string) $input['css_status'] : '';
		$settings['css_status']       = in_array( $css_status, array( '', 'ok', 'missing', 'unchecked' ), true ) ? $css_status : '';
		$settings['css_face']         = WPFonts_Link::face_name( isset( $input['css_face'] ) ? $input['css_face'] : '' );
		foreach ( self::system_codes() as $code ) {
			$key = 'system_' . $code;
			if ( array_key_exists( $key, $input ) ) {
				$settings[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			}
		}
		if ( array_key_exists( 'faces', $input ) ) {
			$settings['faces'] = self::clean_stored_faces( $input['faces'] );
		}
		foreach ( array( 'cjk_fallback', 'cjk_body', 'cjk_heading' ) as $key ) {
			$settings[ $key ] = self::clean_cjk_choice( isset( $input[ $key ] ) ? $input[ $key ] : '' );
		}
		return $settings;
	}

	/**
	 * Sanitize the settings screen.
	 *
	 * @param array $input Form fields.
	 * @return array
	 */
	private static function sanitize_form( array $input ) {
		$prev          = self::get();
		$switch_syhtcn = isset( $input['switch_syhtcn'] ) && '1' === (string) $input['switch_syhtcn'];
		if ( $switch_syhtcn ) {
			$input = self::apply_syhtcn_switch( $prev, $input );
		}
		$surface = isset( $input['surface'] ) ? (string) $input['surface'] : 'simple';
		$next    = WPFonts_Link::merge_public( $prev, $input, $surface );
		if ( 'advanced' === $surface && isset( $input['custom_cdn_host'] ) && '' !== trim( (string) $input['custom_cdn_host'] ) && '' === $next['custom_cdn_host'] ) {
			self::note( 'custom_host_rejected' );
		}
		$key     = self::api_key();
		$changed = false;

		if ( isset( $input['api_key'] ) || ! empty( $input['clear_api_key'] ) ) {
			if ( ! empty( $input['clear_api_key'] ) ) {
				$key     = '';
				$changed = true;
				delete_option( self::KEY_OPTION );
			} elseif ( isset( $input['api_key'] ) && '' !== trim( (string) $input['api_key'] ) ) {
				$clean = self::clean_secret( $input['api_key'] );
				if ( '' === $clean ) {
					self::note( 'rejected' );
				} elseif ( ! hash_equals( $key, $clean ) ) {
					$key     = $clean;
					$changed = true;
					update_option( self::KEY_OPTION, $clean, false );
				}
			}
		}

		if ( ! empty( $input['clear_subset_secret'] ) ) {
			delete_option( self::SUBSET_SECRET_OPTION );
		} elseif ( isset( $input['subset_secret'] ) && '' !== trim( (string) $input['subset_secret'] ) ) {
			$clean_subset_key = self::clean_secret( $input['subset_secret'] );
			if ( '' !== $clean_subset_key ) {
				update_option( self::SUBSET_SECRET_OPTION, $clean_subset_key, false );
			} else {
				self::note( 'subset_rejected' );
			}
		}

		if ( isset( $input['reset_subset_breaker'] ) && '1' === (string) $input['reset_subset_breaker'] && class_exists( 'WPFonts_Precision_Subset', false ) ) {
			WPFonts_Precision_Subset::reset_breaker();
		}

		$next = self::apply_form_lists( $prev, $next, $input );
		if ( $switch_syhtcn && empty( $input['families_form'] ) && isset( $next['faces'] ) && is_array( $next['faces'] ) ) {
			$next['faces'] = self::replace_syhtcjk_faces( $next['faces'], $next['subset'] );
		}

		if ( '' === $key ) {
			$next['key_status']  = '';
			$next['key_checked'] = 0;
			if ( $changed ) {
				delete_option( self::KEY_OPTION );
			}
			$next['css_status'] = '';
			$next['css_face']   = '';
			return self::refresh_css( $next );
		}

		$should_check = ! empty( $next['cdn_enabled'] ) && ( $changed || 'advanced' === $surface || '' === $prev['key_status'] );
		if ( $changed && empty( $next['cdn_enabled'] ) ) {
			$next['key_status']  = '';
			$next['key_checked'] = 0;
			$next['css_status']  = '';
			$next['css_face']    = '';
			return $next;
		}
		if ( $should_check ) {
			$next['key_status']  = WPFonts_Health::query( $key );
			$next['key_checked'] = time();
		}
		$next['css_status'] = isset( $prev['css_status'] ) ? (string) $prev['css_status'] : '';
		$next['css_face']   = isset( $prev['css_face'] ) ? (string) $prev['css_face'] : '';
		if ( self::stylesheet_changed( $prev, $next ) ) {
			$next['css_status'] = '';
			$next['css_face']   = '';
		}
		return self::refresh_css( $next );
	}

	/**
	 * Whether the public stylesheet address changed.
	 *
	 * @param array $prev Previous public settings.
	 * @param array $next Next public settings.
	 * @return bool
	 */
	private static function stylesheet_changed( array $prev, array $next ) {
		return WPFonts_Link::stylesheet_url( $prev ) !== WPFonts_Link::stylesheet_url( $next );
	}

	/**
	 * Remember a one-shot admin note for this user.
	 *
	 * @param string $code Note code.
	 * @return void
	 */
	public static function note( $code ) {
		if ( ! function_exists( 'get_current_user_id' ) || ! function_exists( 'set_transient' ) ) {
			return;
		}
		$user = (int) get_current_user_id();
		if ( $user < 1 ) {
			return;
		}
		set_transient( 'wpfonts_note_' . $user, (string) $code, 60 );
	}

	/**
	 * Take and clear the one-shot admin note.
	 *
	 * @return string
	 */
	public static function pull_note() {
		if ( ! function_exists( 'get_current_user_id' ) || ! function_exists( 'get_transient' ) ) {
			return '';
		}
		$user = (int) get_current_user_id();
		if ( $user < 1 ) {
			return '';
		}
		$key  = 'wpfonts_note_' . $user;
		$note = get_transient( $key );
		if ( ! is_string( $note ) || '' === $note ) {
			return '';
		}
		delete_transient( $key );
		return $note;
	}

	/**
	 * Copy system toggles and the requested cloud faces onto a form save.
	 *
	 * @param array $prev  Saved public settings.
	 * @param array $next  Sanitized public fields.
	 * @param array $input Raw form input.
	 * @return array
	 */
	private static function apply_form_lists( array $prev, array $next, array $input ) {
		foreach ( self::system_codes() as $code ) {
			$key = 'system_' . $code;
			if ( ! empty( $input['system_form'] ) ) {
				$next[ $key ] = ( isset( $input[ $key ] ) && '1' === (string) $input[ $key ] ) ? 1 : 0;
			} else {
				$next[ $key ] = empty( $prev[ $key ] ) ? 0 : 1;
			}
		}
		if ( ! empty( $input['families_form'] ) ) {
			$tokens   = self::requested_tokens( $input, isset( $next['family'] ) ? $next['family'] : '' );
			$previous = self::saved_faces( $prev );
			$by       = array();
			foreach ( $previous as $face ) {
				$by[ $face['family'] ] = $face;
			}
			$faces = array();
			foreach ( $tokens as $token ) {
				if ( isset( $by[ $token ] ) ) {
					$row           = $by[ $token ];
					$row['subset'] = $next['subset'];
					if ( $by[ $token ]['subset'] !== $next['subset'] ) {
						$row['css_face'] = '';
					}
					$faces[] = $row;
					continue;
				}
				$faces[] = array(
					'family'   => $token,
					'name'     => self::catalog_name( $token ),
					'css_face' => '',
					'subset'   => $next['subset'],
				);
			}
			$next['faces'] = $faces;
		} elseif ( array_key_exists( 'faces', $prev ) ) {
			$next['faces'] = $prev['faces'];
		}
		if ( class_exists( 'WPFonts_CJK', false ) ) {
			$next = WPFonts_CJK::apply_settings( $prev, $next, $input );
		} else {
			foreach ( array( 'cjk_fallback', 'cjk_body', 'cjk_heading' ) as $key ) {
				$next[ $key ] = self::clean_cjk_choice( isset( $prev[ $key ] ) ? $prev[ $key ] : '' );
			}
		}
		return $next;
	}

	/**
	 * Stored Chinese assignment, or empty when it is not pkg: or cloud:.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean_cjk_choice( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( ! preg_match( '/^(pkg|cloud):([a-z0-9-]{1,120})$/', $value, $matches ) ) {
			return '';
		}
		$id = trim( $matches[2], '-' );
		if ( '' === $id || strlen( $id ) > 120 ) {
			return '';
		}
		return $matches[1] . ':' . $id;
	}

	/**
	 * wenfeng-* tokens from the checkboxes and the manual field, in order.
	 *
	 * @param array  $input  Form input.
	 * @param string $family Manual family field.
	 * @return string[]
	 */
	private static function requested_tokens( array $input, $family ) {
		$raw = array();
		if ( isset( $input['families'] ) && is_array( $input['families'] ) ) {
			$raw = $input['families'];
		}
		$raw[] = $family;
		$out   = array();
		foreach ( $raw as $value ) {
			$token = WPFonts_Link::token( $value, 80 );
			if ( '' === $token || 0 !== strpos( $token, 'wenfeng-' ) || in_array( $token, $out, true ) ) {
				continue;
			}
			$out[] = $token;
			if ( count( $out ) >= self::MAX_FACES ) {
				break;
			}
		}
		return $out;
	}
}
