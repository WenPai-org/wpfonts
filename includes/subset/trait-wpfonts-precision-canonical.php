<?php
/**
 * Pure UTF-8 codepoint extraction, HTML/admin-bar stripping, and deterministic
 * canonicalization matching `windfonts-subsetd` (`src/canonical.rs`).
 *
 * Strips `<script>`, `<style>`, HTML comments, `#wpadminbar`, `<noscript>`,
 * `<template>`, and `<svg>`, decodes HTML5 entities, normalizes `&nbsp;` (`U+00A0`)
 * to ASCII space (`U+0020`), and drops controls and zero-width paste artifacts so
 * logged-in editors and anonymous visitors produce identical canonical signatures.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Precision_Canonical_Trait {

	/**
	 * Remove balanced `#wpadminbar` subtrees so logged-in and anonymous views hash identically.
	 *
	 * @param string $html Raw HTML fragment or full document.
	 * @return string
	 */
	public static function strip_admin_bar( $html ) {
		$out   = (string) $html;
		$guard = 0;
		$open  = '/<([a-zA-Z][a-zA-Z0-9:-]*)\b[^>]*\bid\s*=\s*(?:["\']wpadminbar["\']|wpadminbar)(?![a-zA-Z0-9_-])[^>]*>/i';
		while ( $guard < 8 && preg_match( $open, $out, $match, PREG_OFFSET_CAPTURE ) ) {
			++$guard;
			$start = (int) $match[0][1];
			$open_text = (string) $match[0][0];
			$end   = self::find_balanced_close( $out, strtolower( $match[1][0] ), $start + strlen( $open_text ), $open_text );
			$out   = substr( $out, 0, $start ) . substr( $out, $end );
		}
		return $out;
	}

	/**
	 * Strip non-content HTML blocks (`script`, `style`, comments, `#wpadminbar`,
	 * `noscript`, `template`, `svg`) before tag extraction or text canonicalization.
	 *
	 * @param string $html Raw HTML markup.
	 * @return string
	 */
	public static function strip_non_content_blocks( $html ) {
		$clean = (string) $html;
		if ( '' === $clean ) {
			return '';
		}
		$clean = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $clean ) ?? $clean;
		$clean = preg_replace( '/<!--[\s\S]*?-->/', '', $clean ) ?? $clean;
		return self::strip_tag_blocks( self::strip_admin_bar( $clean ), array( 'noscript', 'template', 'svg' ) );
	}

	/**
	 * Remove balanced blocks for each tag name (handles nested `<svg>` and `<template>`).
	 *
	 * @param string   $html HTML string.
	 * @param string[] $tags Lowercase tag names.
	 * @return string
	 */
	private static function strip_tag_blocks( $html, array $tags ) {
		foreach ( $tags as $tag ) {
			$q_tag   = preg_quote( (string) $tag, '/' );
			$pattern = '/<' . $q_tag . '\b[^>]*>/i';
			$guard   = 0;
			while ( $guard < 64 && preg_match( $pattern, $html, $open, PREG_OFFSET_CAPTURE ) ) {
				++$guard;
				$start = (int) $open[0][1];
				$end   = self::find_balanced_close( $html, $tag, $start + strlen( $open[0][0] ), $open[0][0] );
				$html  = substr( $html, 0, $start ) . substr( $html, $end );
			}
		}
		return $html;
	}

	/**
	 * Locate the byte offset immediately after the matching closing tag for `$tag`.
	 *
	 * @param string $html     HTML string.
	 * @param string $tag      Lowercase element tag name.
	 * @param int    $offset   Byte offset immediately after opening tag.
	 * @param string $open_tag Matched opening tag string.
	 * @return int
	 */
	private static function find_balanced_close( $html, $tag, $offset, $open_tag ) {
		if ( '/>' === substr( rtrim( $open_tag ), -2 ) ) {
			return $offset;
		}
		$token = '/<(\/?)' . preg_quote( $tag, '/' ) . '\b[^>]*>/i';
		$depth = 1;
		$pos   = $offset;
		while ( $depth > 0 && preg_match( $token, $html, $step, PREG_OFFSET_CAPTURE, $pos ) ) {
			$step_text = (string) $step[0][0];
			$pos       = (int) $step[0][1] + strlen( $step_text );
			if ( '/' === $step[1][0] ) {
				--$depth;
			} elseif ( '/>' !== substr( rtrim( $step_text ), -2 ) ) {
				++$depth;
			}
		}
		return ( 0 === $depth ) ? $pos : strlen( $html );
	}

	/**
	 * Strip non-content blocks, HTML tags, invisible paste artifacts, and decode HTML5 entities.
	 *
	 * @param string|string[] $inputs Raw HTML or text fragments.
	 * @return string
	 */
	public static function strip_html_to_text( $inputs ) {
		$items = is_array( $inputs ) ? $inputs : ( is_scalar( $inputs ) ? array( (string) $inputs ) : array() );
		$parts = array();
		foreach ( $items as $item ) {
			$cleaned = is_scalar( $item ) ? self::strip_single_fragment( (string) $item ) : '';
			if ( '' !== $cleaned ) {
				$parts[] = $cleaned;
			}
		}
		return implode( "\n", $parts );
	}

	/**
	 * Clean one HTML/text fragment into normalized UTF-8 plain text.
	 *
	 * @param string $raw Raw HTML or text fragment.
	 * @return string
	 */
	private static function strip_single_fragment( $raw ) {
		if ( '' === $raw ) {
			return '';
		}
		$decoded  = html_entity_decode( strip_tags( self::strip_non_content_blocks( $raw ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$decoded  = str_replace( "\xC2\xA0", ' ', $decoded );
		$stripped = preg_replace( '/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{206F}\x{FEFF}\x{FFF9}-\x{FFFB}]+/u', '', $decoded );
		$norm     = preg_replace( '/ {2,}/', ' ', is_string( $stripped ) ? $stripped : $decoded );
		return trim( is_string( $norm ) ? $norm : $decoded, " \t\n\r\0\x0B" );
	}

	/**
	 * Whether a Unicode scalar is a filtered C0/DEL/C1 control, zero-width artifact,
	 * or variation selector; `normalize_codepoint()` matches `windfonts-subsetd`.
	 *
	 * @param int $cp Unicode scalar value.
	 * @return bool
	 */
	public static function is_filtered_control( $cp ) {
		return $cp <= 0x001F || ( $cp >= 0x007F && $cp <= 0x009F );
	}

	/**
	 * @param int $cp Unicode scalar value.
	 * @return bool
	 */
	public static function is_filtered_zero_width( $cp ) {
		return 0x00AD === $cp
			|| ( $cp >= 0x200B && $cp <= 0x200F )
			|| ( $cp >= 0x202A && $cp <= 0x202E )
			|| ( $cp >= 0x2060 && $cp <= 0x2064 )
			|| ( $cp >= 0x2066 && $cp <= 0x206F )
			|| 0xFEFF === $cp
			|| ( $cp >= 0xFFF9 && $cp <= 0xFFFB );
	}

	/**
	 * @param int $cp Unicode scalar value.
	 * @return bool
	 */
	public static function is_variation_selector( $cp ) {
		return ( $cp >= 0xFE00 && $cp <= 0xFE0F ) || ( $cp >= 0xE0100 && $cp <= 0xE01EF );
	}

	/**
	 * Normalize a scalar identically to `windfonts-subsetd::normalize_codepoint`.
	 *
	 * @param int $cp Unicode scalar value.
	 * @return int|null
	 */
	public static function normalize_codepoint( $cp ) {
		if ( 0x00A0 === $cp ) {
			return 0x0020;
		}
		return ( self::is_filtered_control( $cp ) || self::is_filtered_zero_width( $cp ) ) ? null : $cp;
	}

	/**
	 * Decode valid UTF-8 scalars, normalize/filter controls & invisibles, deduplicate, and sort.
	 *
	 * @param string $text Plain UTF-8 text.
	 * @return int[] Sorted unique Unicode scalar values.
	 */
	public static function extract_codepoints( $text ) {
		$bytes = (string) $text;
		$len   = strlen( $bytes );
		$seen  = array();
		$i     = 0;

		while ( $i < $len ) {
			$b0 = ord( $bytes[ $i ] );
			if ( $b0 < 0x80 ) {
				$cp   = $b0;
				$step = 1;
			} elseif ( $b0 >= 0xC2 && $b0 <= 0xDF && $i + 1 < $len ) {
				$b1 = ord( $bytes[ $i + 1 ] );
				if ( 0x80 !== ( $b1 & 0xC0 ) ) {
					++$i;
					continue;
				}
				$cp   = ( ( $b0 & 0x1F ) << 6 ) | ( $b1 & 0x3F );
				$step = 2;
			} elseif ( $b0 >= 0xE0 && $b0 <= 0xEF && $i + 2 < $len ) {
				$b1 = ord( $bytes[ $i + 1 ] );
				$b2 = ord( $bytes[ $i + 2 ] );
				if ( 0x80 !== ( $b1 & 0xC0 ) || 0x80 !== ( $b2 & 0xC0 ) || ( 0xE0 === $b0 && $b1 < 0xA0 ) || ( 0xED === $b0 && $b1 >= 0xA0 ) ) {
					++$i;
					continue;
				}
				$cp   = ( ( $b0 & 0x0F ) << 12 ) | ( ( $b1 & 0x3F ) << 6 ) | ( $b2 & 0x3F );
				$step = 3;
			} elseif ( $b0 >= 0xF0 && $b0 <= 0xF4 && $i + 3 < $len ) {
				$b1 = ord( $bytes[ $i + 1 ] );
				$b2 = ord( $bytes[ $i + 2 ] );
				$b3 = ord( $bytes[ $i + 3 ] );
				if ( 0x80 !== ( $b1 & 0xC0 ) || 0x80 !== ( $b2 & 0xC0 ) || 0x80 !== ( $b3 & 0xC0 ) || ( 0xF0 === $b0 && $b1 < 0x90 ) || ( 0xF4 === $b0 && $b1 > 0x8F ) ) {
					++$i;
					continue;
				}
				$cp   = ( ( $b0 & 0x07 ) << 18 ) | ( ( $b1 & 0x3F ) << 12 ) | ( ( $b2 & 0x3F ) << 6 ) | ( $b3 & 0x3F );
				$step = 4;
			} else {
				++$i;
				continue;
			}
			$i   += $step;
			$norm = self::normalize_codepoint( $cp );
			if ( null !== $norm ) {
				$seen[ $norm ] = true;
			}
		}

		$codepoints = array_keys( $seen );
		sort( $codepoints, SORT_NUMERIC );

		foreach ( $codepoints as $cp ) {
			if ( ! self::is_variation_selector( $cp ) ) {
				return $codepoints;
			}
		}
		return array();
	}

	/**
	 * Encode one Unicode scalar value to UTF-8.
	 *
	 * @param int $cp Unicode scalar value.
	 * @return string
	 */
	public static function codepoint_to_utf8( $cp ) {
		$cp = (int) $cp;
		if ( $cp < 0 || $cp > 0x10FFFF || ( $cp >= 0xD800 && $cp <= 0xDFFF ) ) {
			return '';
		}
		if ( $cp < 0x80 ) {
			return chr( $cp );
		}
		if ( $cp < 0x800 ) {
			return chr( 0xC0 | ( $cp >> 6 ) ) . chr( 0x80 | ( $cp & 0x3F ) );
		}
		if ( $cp < 0x10000 ) {
			return chr( 0xE0 | ( $cp >> 12 ) ) . chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $cp & 0x3F ) );
		}
		return chr( 0xF0 | ( $cp >> 18 ) ) . chr( 0x80 | ( ( $cp >> 12 ) & 0x3F ) ) . chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $cp & 0x3F ) );
	}

	/**
	 * Compact CSS `unicode-range` matching `windfonts-subsetd` (`build_unicode_range`).
	 *
	 * @param int[] $codepoints Sorted unique codepoints.
	 * @return string
	 */
	public static function unicode_range( array $codepoints ) {
		$total = count( $codepoints );
		if ( 0 === $total ) {
			return '';
		}
		$ranges = array();
		$start  = (int) $codepoints[0];
		$prev   = $start;
		for ( $i = 1; $i < $total; $i++ ) {
			$cp = (int) $codepoints[ $i ];
			if ( $cp === $prev + 1 ) {
				$prev = $cp;
				continue;
			}
			$ranges[] = ( $start === $prev ) ? sprintf( 'U+%04X', $start ) : sprintf( 'U+%04X-%04X', $start, $prev );
			$start    = $cp;
			$prev     = $cp;
		}
		$ranges[] = ( $start === $prev ) ? sprintf( 'U+%04X', $start ) : sprintf( 'U+%04X-%04X', $start, $prev );
		return implode( ',', $ranges );
	}

	/**
	 * Canonicalize text or HTML inputs into sorted unique codepoints, hex, unicode_range, and hash.
	 *
	 * @param string|string[] $inputs     Raw HTML/text inputs.
	 * @param bool            $strip_html True to strip HTML tags and decode entities first.
	 * @return array{codepoints:int[],count:int,text:string,hex:string,unicode_range:string,hash:string}
	 */
	public static function canonicalize( $inputs, $strip_html = true ) {
		$plain = $strip_html
			? self::strip_html_to_text( $inputs )
			: ( is_array( $inputs ) ? implode( "\n", $inputs ) : (string) $inputs );
		$cps   = self::extract_codepoints( $plain );
		$text  = '';
		$hexes = array();
		foreach ( $cps as $cp ) {
			$text   .= self::codepoint_to_utf8( $cp );
			$hexes[] = sprintf( '%04x', $cp );
		}
		$sorted_hex = implode( ',', $hexes );
		return array(
			'codepoints'    => $cps,
			'count'         => count( $cps ),
			'text'          => $text,
			'hex'           => $sorted_hex,
			'unicode_range' => self::unicode_range( $cps ),
			'hash'          => '' === $sorted_hex ? '' : hash( 'sha256', $sorted_hex ),
		);
	}

	/**
	 * Deterministic cache key matching `windfonts-subsetd` (`<font_id>:<v0|v1>:<sorted_hex>`).
	 *
	 * @param string $font_slug  Safe font id.
	 * @param string $sorted_hex Canonical comma-separated hex codepoints.
	 * @param bool   $vertical   Vertical layout flag.
	 * @return string
	 */
	public static function cache_key( $font_slug, $sorted_hex, $vertical = false ) {
		return hash( 'sha256', (string) $font_slug . ':' . ( $vertical ? 'v1' : 'v0' ) . ':' . (string) $sorted_hex );
	}
}
