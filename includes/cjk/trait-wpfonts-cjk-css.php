<?php
/**
 * WPFonts CJK frontend/editor CSS composition and enqueueing.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_CJK_CSS_Trait {

	/**
	 * Plugin CSS for the front and the editor.
	 *
	 * Pass global CSS to also emit `.has-*-font-family` copies with the
	 * fallback inserted and `!important` kept. Null reads the live stylesheet
	 * when WordPress provides it.
	 *
	 * @param string|null $global_css Global stylesheet, or null to read it.
	 * @param array|null  $roles      Resolved families. Null reads settings.
	 * @return string
	 */
	public static function frontend_css( $global_css = null, $roles = null ) {
		if ( ! is_array( $roles ) ) {
			$roles = self::resolved();
		}
		if ( null === $global_css ) {
			$global_css = '';
			if ( function_exists( 'wp_get_global_stylesheet' ) ) {
				$got = wp_get_global_stylesheet();
				if ( is_string( $got ) ) {
					$global_css = $got;
				}
			}
		}
		return self::compose_css( $roles, is_string( $global_css ) ? $global_css : '' );
	}

	/**
	 * Body, heading, metric-matched local `@font-face` rules, and `.has-*-font-family` rules.
	 *
	 * @param array  $roles      Resolved families.
	 * @param string $global_css Global stylesheet text. May be empty.
	 * @return string
	 */
	public static function compose_css( array $roles, $global_css ) {
		$body             = isset( $roles['body'] ) ? self::safe_family( $roles['body'] ) : '';
		$heading          = isset( $roles['heading'] ) ? self::safe_family( $roles['heading'] ) : '';
		$fallback         = isset( $roles['fallback'] ) ? self::safe_family( $roles['fallback'] ) : '';
		$body_override    = ! empty( $roles['body_override'] ) && '' !== $body && $body !== $fallback;
		$heading_override = ! empty( $roles['heading_override'] ) && '' !== $heading && $heading !== $fallback;
		$chunks           = array();

		$seen_faces = array();
		foreach ( array( $body, $heading ) as $active_family ) {
			if ( '' === $active_family || isset( $seen_faces[ $active_family ] ) ) {
				continue;
			}
			$seen_faces[ $active_family ] = true;
			$face_rule                    = self::fallback_face_rule( $active_family );
			if ( '' !== $face_rule ) {
				$chunks[] = $face_rule;
			}
		}

		$body_stack    = '' !== $body ? self::family_with_local_fallback( $body ) : '';
		$heading_stack = '' !== $heading ? self::family_with_local_fallback( $heading ) : '';

		if ( '' !== $body_stack && ! $body_override ) {
			$chunks[] = ':where(body,.wp-site-blocks,.entry-content,.wp-block-post-content,.editor-styles-wrapper){font-family:' . $body_stack . ';}';
		}
		if ( '' !== $heading_stack && ! $heading_override ) {
			$chunks[] = ':where(h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-post-title,.entry-title,.wp-block-site-title){font-family:' . $heading_stack . ';}';
		}
		if ( '' !== $fallback && is_string( $global_css ) && '' !== $global_css ) {
			$overrides = self::has_font_family_overrides( $global_css, $fallback );
			if ( '' !== $overrides ) {
				$chunks[] = $overrides;
			}
		}
		if ( $body_override && '' !== $body_stack ) {
			$chunks[] = 'body,.wp-site-blocks,.entry-content,.wp-block-post-content,.editor-styles-wrapper{font-family:' . $body_stack . ' !important;}';
		}
		if ( $heading_override && '' !== $heading_stack ) {
			$chunks[] = 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-post-title,.entry-title,.wp-block-site-title{font-family:' . $heading_stack . ' !important;}';
			$chunks[] = ':is(h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-post-title,.entry-title,.wp-block-site-title)[class*="-font-family"]{font-family:' . $heading_stack . ' !important;}';
		}
		if ( array() === $chunks ) {
			return '';
		}
		return implode( "\n", $chunks );
	}

	/**
	 * Copies of `.has-*-font-family` rules with the fallback inserted.
	 *
	 * Preset variables in the same stylesheet are expanded first, so a rule
	 * that only points at `var(--wp--preset--font-family--*)` still receives
	 * a literal stack. The copy uses the original selector and `!important`.
	 *
	 * @param string $css    Stylesheet text.
	 * @param string $family CSS family name.
	 * @return string
	 */
	public static function has_font_family_overrides( $css, $family ) {
		$family = self::safe_family( $family );
		if ( '' === $family || ! is_string( $css ) || '' === $css ) {
			return '';
		}
		$vars = array();
		if ( preg_match_all( '/(--wp--preset--font-family--[a-z0-9-]+)\s*:\s*([^;}{]+)/i', $css, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $match ) {
				$vars[ strtolower( $match[1] ) ] = trim( $match[2] );
			}
		}
		if ( ! preg_match_all( '/([^{}@]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER ) ) {
			return '';
		}
		$out   = '';
		$count = 0;
		foreach ( $rules as $rule ) {
			if ( $count >= 80 ) {
				break;
			}
			$selector = trim( $rule[1] );
			if ( ! preg_match( '/\.has-[a-z0-9-]+-font-family(?![a-z0-9-])/i', $selector ) ) {
				continue;
			}
			if ( preg_match( '/[<>{}\\\\]|expression\s*\(|url\s*\(/i', $selector ) ) {
				continue;
			}
			if ( ! preg_match( '/(?<!-)font-family\s*:\s*([^;}{]+)/i', $rule[2], $decl ) ) {
				continue;
			}
			$expanded = self::expand_preset_vars( $decl[1], $vars );
			$next     = self::append_family( $expanded, $family );
			if ( ! self::stack_has_family( $next, $family ) ) {
				continue;
			}
			if ( ! preg_match( '/!important\s*$/i', $next ) ) {
				$next .= ' !important';
			}
			if ( preg_match( '/[<>{}]|expression\s*\(|url\s*\(/i', $next ) ) {
				continue;
			}
			$out .= $selector . '{font-family:' . $next . '}';
			++$count;
		}
		return $out;
	}

	/**
	 * Front styles. The editor has its own call.
	 *
	 * @return void
	 */
	public static function enqueue_front() {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}
		self::enqueue_style();
	}

	/**
	 * Editor canvas. `enqueue_block_assets` also runs on the front.
	 *
	 * @return void
	 */
	public static function enqueue_editor() {
		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return;
		}
		self::enqueue_style();
	}

	/**
	 * Attach the inline stylesheet once.
	 *
	 * @return void
	 */
	private static function enqueue_style() {
		if ( self::$enqueued || ! function_exists( 'wp_register_style' ) || ! function_exists( 'wp_add_inline_style' ) ) {
			return;
		}
		$css = self::frontend_css();
		if ( '' === $css ) {
			return;
		}
		$version = defined( 'WPFONTS_VERSION' ) ? WPFONTS_VERSION : false;
		if ( ! function_exists( 'wp_style_is' ) || ! wp_style_is( 'wpfonts-cjk', 'registered' ) ) {
			wp_register_style( 'wpfonts-cjk', false, array(), $version );
		}
		wp_enqueue_style( 'wpfonts-cjk' );
		wp_add_inline_style( 'wpfonts-cjk', $css );
		self::$enqueued = true;
	}

	/**
	 * Replace preset variables in a stack with the values from the same sheet.
	 *
	 * @param string $value Stack, possibly with `!important`.
	 * @param array  $vars  Custom property name => value.
	 * @return string
	 */
	private static function expand_preset_vars( $value, array $vars ) {
		$value     = trim( (string) $value );
		$important = false;
		if ( preg_match( '/^(.*?)(\s*!important)\s*$/i', $value, $matches ) ) {
			$value     = trim( $matches[1] );
			$important = true;
		}
		$parts = self::split_stack( $value );
		foreach ( $parts as $index => $part ) {
			if ( ! preg_match( '/^var\(\s*(--wp--preset--font-family--[a-z0-9-]+)/i', $part, $matches ) ) {
				continue;
			}
			$key = strtolower( $matches[1] );
			if ( ! isset( $vars[ $key ] ) ) {
				continue;
			}
			$replacement = trim( (string) $vars[ $key ] );
			$replacement = preg_replace( '/\s*!important\s*$/i', '', $replacement );
			if ( is_string( $replacement ) ) {
				$parts[ $index ] = trim( $replacement );
			}
		}
		$out = implode( ', ', $parts );
		if ( $important ) {
			$out .= ' !important';
		}
		return $out;
	}

	/**
	 * Whether the stack already names this family.
	 *
	 * @param string $value  Stack.
	 * @param string $family CSS family name.
	 * @return bool
	 */
	private static function stack_has_family( $value, $family ) {
		$stack = trim( (string) $value );
		if ( preg_match( '/^(.*?)(\s*!important)\s*$/i', $stack, $matches ) ) {
			$stack = trim( $matches[1] );
		}
		foreach ( self::split_stack( $stack ) as $part ) {
			if ( self::same_family( $part, $family ) ) {
				return true;
			}
		}
		return false;
	}
}
