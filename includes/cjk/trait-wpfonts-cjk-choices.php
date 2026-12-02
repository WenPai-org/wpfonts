<?php
/**
 * WPFonts CJK fallback choices, settings application, and stylesheet rewriting.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_CJK_Choices_Trait {

	/**
	 * Keep a stored choice, or return empty when it is not one of ours.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean_choice( $value ) {
		if ( class_exists( 'WPFonts_Settings', false ) ) {
			return WPFonts_Settings::clean_cjk_choice( $value );
		}
		return '';
	}

	/**
	 * Copy the three choices onto a settings save.
	 *
	 * A form without `cjk_form` keeps the stored values. That includes the
	 * health check and the migration writer, which do not post these fields.
	 *
	 * @param array $prev  Saved public settings.
	 * @param array $next  Sanitized public fields.
	 * @param array $input Raw form input.
	 * @return array
	 */
	public static function apply_settings( array $prev, array $next, array $input ) {
		if ( ! empty( $input['cjk_form'] ) ) {
			foreach ( self::KEYS as $key ) {
				$next[ $key ] = self::clean_choice( isset( $input[ $key ] ) ? $input[ $key ] : '' );
			}
			return $next;
		}
		foreach ( self::KEYS as $key ) {
			$next[ $key ] = self::clean_choice( isset( $prev[ $key ] ) ? $prev[ $key ] : '' );
		}
		return $next;
	}

	/**
	 * Enabled packages and confirmed 文风云 faces a site owner can pick.
	 *
	 * The value is stored. The CSS name is the package family, or the cloud
	 * face declared in its stylesheet. A disabled package is omitted.
	 *
	 * @return array<int,array{value:string,label:string,group:string,css:string}>
	 */
	public static function choices() {
		$out  = array();
		$seen = array();
		if ( class_exists( 'WPFonts_Packages', false ) && class_exists( 'WPFonts_Library', false ) ) {
			foreach ( WPFonts_Packages::all() as $package ) {
				if ( empty( $package['enabled'] ) ) {
					continue;
				}
				$id  = isset( $package['id'] ) ? WPFonts_Packages::clean_id( $package['id'] ) : '';
				$css = WPFonts_Library::plain_family( isset( $package['family'] ) ? $package['family'] : '' );
				if ( '' === $id || '' === $css ) {
					continue;
				}
				$value = self::clean_choice( 'pkg:' . $id );
				if ( '' === $value || isset( $seen[ $value ] ) ) {
					continue;
				}
				$seen[ $value ] = true;
				$name           = isset( $package['name'] ) ? trim( (string) $package['name'] ) : '';
				if ( '' === $name ) {
					$name = $css;
				}
				$out[] = array(
					'value' => $value,
					'label' => $name,
					'group' => 'package',
					'css'   => $css,
				);
			}
		}
		if ( class_exists( 'WPFonts_Settings', false ) && class_exists( 'WPFonts_Library', false ) ) {
			$settings = WPFonts_Settings::get();
			foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
				$token = isset( $face['family'] ) ? (string) $face['family'] : '';
				$css   = WPFonts_Library::plain_family( isset( $face['css_face'] ) ? $face['css_face'] : '' );
				if ( '' === $token || '' === $css || 0 !== strpos( $token, 'wenfeng-' ) ) {
					continue;
				}
				$value = self::clean_choice( 'cloud:' . $token );
				if ( '' === $value || isset( $seen[ $value ] ) ) {
					continue;
				}
				$seen[ $value ] = true;
				$name           = isset( $face['name'] ) ? trim( (string) $face['name'] ) : '';
				if ( '' === $name ) {
					$name = $css;
				}
				$out[] = array(
					'value' => $value,
					'label' => $name,
					'group' => 'cloud',
					'css'   => $css,
				);
			}
		}
		return $out;
	}

	/**
	 * CSS family for a stored choice, or empty when it is not available.
	 *
	 * @param string $choice pkg:{id} or cloud:{token}.
	 * @return string
	 */
	public static function css_family( $choice ) {
		$choice = self::clean_choice( $choice );
		if ( '' === $choice ) {
			return '';
		}
		foreach ( self::choices() as $row ) {
			if ( $row['value'] === $choice ) {
				return $row['css'];
			}
		}
		return '';
	}

	/**
	 * Families to print. Empty body and heading follow the site fallback.
	 *
	 * An override is a body or heading choice whose CSS name differs from the
	 * fallback. Overrides replace that element's font. The fallback is appended.
	 *
	 * @param array|null $settings Public settings. Null reads the option.
	 * @return array{fallback:string,body:string,heading:string,body_override:bool,heading_override:bool}
	 */
	public static function resolved( $settings = null ) {
		if ( ! is_array( $settings ) ) {
			$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
		}
		$fallback = self::css_family( isset( $settings['cjk_fallback'] ) ? $settings['cjk_fallback'] : '' );
		$body     = self::css_family( isset( $settings['cjk_body'] ) ? $settings['cjk_body'] : '' );
		$heading  = self::css_family( isset( $settings['cjk_heading'] ) ? $settings['cjk_heading'] : '' );
		if ( '' === $body ) {
			$body = $fallback;
		}
		if ( '' === $heading ) {
			$heading = $fallback;
		}
		return array(
			'fallback'         => $fallback,
			'body'             => $body,
			'heading'          => $heading,
			'body_override'    => ( '' !== $body && $body !== $fallback ),
			'heading_override' => ( '' !== $heading && $heading !== $fallback ),
		);
	}

	/**
	 * One line for the overview. Off until a choice still resolves.
	 *
	 * @return array{on:bool,text:string}
	 */
	public static function overview() {
		$roles = self::resolved();
		if ( '' === $roles['fallback'] && '' === $roles['body'] && '' === $roles['heading'] ) {
			return array(
				'on'   => false,
				'text' => __( '未指定，前台使用系统中文。安装字体包或开启文风云后，可在设置里选择。', 'wpfonts' ),
			);
		}
		return array(
			'on'   => true,
			'text' => __( '已指定中文回退，正文、标题和西文后的中文都会使用。', 'wpfonts' ),
		);
	}

	/**
	 * Append the Chinese family inside generated global styles.
	 *
	 * The string is the stylesheet WordPress already built. This does not read
	 * or write theme.json or the wp_global_styles post. `@font-face` names are
	 * left as they are. A declaration that is only a preset variable is left
	 * as well, because the variable itself is updated.
	 *
	 * @param mixed $stylesheet Generated CSS.
	 * @param mixed $types      Stylesheet types. Unused.
	 * @return mixed
	 */
	public static function filter_global_stylesheet( $stylesheet, $types = null ) {
		unset( $types );
		if ( ! is_string( $stylesheet ) || '' === $stylesheet ) {
			return $stylesheet;
		}
		$roles = self::resolved();
		if ( '' === $roles['fallback'] ) {
			return $stylesheet;
		}
		return self::rewrite_stylesheet( $stylesheet, $roles['fallback'] );
	}

	/**
	 * Insert one family into preset variables and font-family declarations.
	 *
	 * @param string $css    Stylesheet text.
	 * @param string $family CSS family name, unquoted.
	 * @return string
	 */
	public static function rewrite_stylesheet( $css, $family ) {
		if ( ! is_string( $css ) ) {
			return '';
		}
		$family = self::safe_family( $family );
		if ( '' === $family || '' === $css ) {
			return $css;
		}
		$blocks = array();
		$masked = preg_replace_callback(
			'/@font-face\s*\{[^}]*\}/i',
			static function ( $matches ) use ( &$blocks ) {
				$token    = '___WPFONTS_HOLD_' . count( $blocks ) . '___';
				$blocks[] = $matches[0];
				return $token;
			},
			$css
		);
		if ( ! is_string( $masked ) ) {
			return $css;
		}
		$masked = preg_replace_callback(
			'/(--wp--preset--font-family--[a-z0-9-]+)\s*:\s*([^;}{]+)/i',
			static function ( $matches ) use ( $family ) {
				return $matches[1] . ':' . self::append_family( $matches[2], $family );
			},
			$masked
		);
		if ( ! is_string( $masked ) ) {
			return $css;
		}
		$masked = preg_replace_callback(
			'/(?<!-)font-family\s*:\s*([^;}{]+)/i',
			static function ( $matches ) use ( $family ) {
				return 'font-family:' . self::append_family( $matches[1], $family );
			},
			$masked
		);
		if ( ! is_string( $masked ) ) {
			return $css;
		}
		foreach ( $blocks as $index => $block ) {
			$masked = str_replace( '___WPFONTS_HOLD_' . $index . '___', $block, $masked );
		}
		return $masked;
	}

	/**
	 * Insert a family before the first generic, or at the end when there is none.
	 *
	 * A stack that is only `var(...)` is returned unchanged so a preset variable
	 * rewrite stays the one edit. A family that is
	 * already present is left in place. `!important` stays at the end.
	 *
	 * @param string $value  Font stack, possibly with !important.
	 * @param string $family CSS family name, unquoted.
	 * @return string
	 */
	public static function append_family( $value, $family ) {
		$original = trim( (string) $value );
		$family   = self::safe_family( $family );
		if ( '' === $family || '' === $original ) {
			return $original;
		}
		$important = false;
		$stack     = $original;
		if ( preg_match( '/^(.*?)(\s*!important)\s*$/i', $stack, $matches ) ) {
			$stack     = trim( $matches[1] );
			$important = true;
		}
		$parts = self::split_stack( $stack );
		if ( array() === $parts ) {
			return $original;
		}
		if ( 1 === count( $parts ) && self::is_css_wide( $parts[0] ) ) {
			return $original;
		}
		$only_vars = true;
		foreach ( $parts as $part ) {
			if ( self::same_family( $part, $family ) ) {
				return $original;
			}
			if ( ! preg_match( '/^var\(/i', $part ) ) {
				$only_vars = false;
			}
		}
		if ( $only_vars ) {
			return $original;
		}
		$insert_at = count( $parts );
		foreach ( $parts as $index => $part ) {
			if ( self::is_generic( $part ) ) {
				$insert_at = $index;
				break;
			}
		}
		array_splice( $parts, $insert_at, 0, array( '"' . $family . '"' ) );
		$out = implode( ', ', $parts );
		if ( $important ) {
			$out .= ' !important';
		}
		return $out;
	}
}
