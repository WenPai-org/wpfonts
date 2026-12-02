<?php
/**
 * WPFonts CJK frontend/editor CSS composition, enqueueing, and stack parser.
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
	 * @param string|null    $global_css Global stylesheet, or null to read it.
	 * @param array|null     $roles      Resolved families. Null reads settings.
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
	 * Body, heading, and `.has-*-font-family` rules for one assignment.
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
		if ( '' !== $body && ! $body_override ) {
			$chunks[] = ':where(body,.wp-site-blocks,.entry-content,.wp-block-post-content,.editor-styles-wrapper){font-family:' . self::quote_family( $body ) . ',sans-serif;}';
		}
		if ( '' !== $heading && ! $heading_override ) {
			$chunks[] = ':where(h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-post-title,.entry-title,.wp-block-site-title){font-family:' . self::quote_family( $heading ) . ',sans-serif;}';
		}
		if ( '' !== $fallback && is_string( $global_css ) && '' !== $global_css ) {
			$overrides = self::has_font_family_overrides( $global_css, $fallback );
			if ( '' !== $overrides ) {
				$chunks[] = $overrides;
			}
		}
		if ( $body_override ) {
			$chunks[] = 'body,.wp-site-blocks,.entry-content,.wp-block-post-content,.editor-styles-wrapper{font-family:' . self::quote_family( $body ) . ',sans-serif !important;}';
		}
		if ( $heading_override ) {
			$quoted   = self::quote_family( $heading );
			$chunks[] = 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-post-title,.entry-title,.wp-block-site-title{font-family:' . $quoted . ',sans-serif !important;}';
			$chunks[] = ':is(h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-post-title,.entry-title,.wp-block-site-title)[class*="-font-family"]{font-family:' . $quoted . ',sans-serif !important;}';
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
	 * Editor canvas. enqueue_block_assets also runs on the front.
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
	 * @param string $value Stack, possibly with !important.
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

	/**
	 * Split a font stack on commas that are not inside quotes or parentheses.
	 *
	 * @param string $value Stack without !important.
	 * @return string[]
	 */
	private static function split_stack( $value ) {
		$parts = array();
		$buf   = '';
		$quote = '';
		$depth = 0;
		$len   = strlen( (string) $value );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $value[ $i ];
			if ( '' !== $quote ) {
				$buf .= $ch;
				if ( $ch === $quote && ( 0 === $i || '\\' !== $value[ $i - 1 ] ) ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $ch || "'" === $ch ) {
				$quote = $ch;
				$buf  .= $ch;
				continue;
			}
			if ( '(' === $ch ) {
				++$depth;
				$buf .= $ch;
				continue;
			}
			if ( ')' === $ch && $depth > 0 ) {
				--$depth;
				$buf .= $ch;
				continue;
			}
			if ( ',' === $ch && 0 === $depth ) {
				$part = trim( $buf );
				if ( '' !== $part ) {
					$parts[] = $part;
				}
				$buf = '';
				continue;
			}
			$buf .= $ch;
		}
		$part = trim( $buf );
		if ( '' !== $part ) {
			$parts[] = $part;
		}
		return $parts;
	}

	/**
	 * Whether this token is a generic family or a CSS-wide keyword.
	 *
	 * @param string $part One stack token.
	 * @return bool
	 */
	private static function is_generic( $part ) {
		$part = self::unquote( $part );
		$part = strtolower( $part );
		$list = array(
			'serif',
			'sans-serif',
			'monospace',
			'cursive',
			'fantasy',
			'system-ui',
			'ui-serif',
			'ui-sans-serif',
			'ui-monospace',
			'ui-rounded',
			'emoji',
			'math',
			'fangsong',
			'inherit',
			'initial',
			'unset',
			'revert',
			'revert-layer',
		);
		return in_array( $part, $list, true );
	}

	/**
	 * Whether this token is inherit, initial, unset, or revert.
	 *
	 * @param string $part One stack token.
	 * @return bool
	 */
	private static function is_css_wide( $part ) {
		$part = strtolower( self::unquote( $part ) );
		return in_array( $part, array( 'inherit', 'initial', 'unset', 'revert', 'revert-layer' ), true );
	}

	/**
	 * Whether two tokens name the same family.
	 *
	 * @param string $part   One stack token.
	 * @param string $family CSS family name, unquoted.
	 * @return bool
	 */
	private static function same_family( $part, $family ) {
		return 0 === strcasecmp( self::unquote( $part ), (string) $family );
	}

	/**
	 * Drop one pair of matching quotes.
	 *
	 * @param string $part Token.
	 * @return string
	 */
	private static function unquote( $part ) {
		$part = trim( (string) $part );
		$len  = strlen( $part );
		if ( $len >= 2 ) {
			$quote = $part[0];
			if ( ( '"' === $quote || "'" === $quote ) && $part[ $len - 1 ] === $quote ) {
				return substr( $part, 1, -1 );
			}
		}
		return $part;
	}

	/**
	 * Family name safe to place in a stylesheet, or empty.
	 *
	 * @param string $family Raw family.
	 * @return string
	 */
	private static function safe_family( $family ) {
		if ( ! class_exists( 'WPFonts_Library', false ) ) {
			return '';
		}
		$family = WPFonts_Library::plain_family( $family );
		if ( '' === $family || false !== strpos( $family, ',' ) ) {
			return '';
		}
		return $family;
	}

	/**
	 * Double-quoted family.
	 *
	 * @param string $family Safe family name.
	 * @return string
	 */
	private static function quote_family( $family ) {
		return '"' . $family . '"';
	}
}
