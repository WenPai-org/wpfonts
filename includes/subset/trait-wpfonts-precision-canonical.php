<?php
/**
 * Pure UTF-8 codepoint extraction, HTML stripping, and deterministic canonicalization
 * matching `windfonts-subsetd` (`src/canonical.rs`).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Precision_Canonical_Trait {

	/**
	 * Strip script/style blocks, HTML tags, and decode HTML5 entities to UTF-8.
	 *
	 * @param string|string[] $inputs Raw HTML or text fragments.
	 * @return string
	 */
	public static function strip_html_to_text( $inputs ) {
		if ( is_array( $inputs ) ) {
			$parts = array();
			foreach ( $inputs as $item ) {
				if ( is_scalar( $item ) ) {
					$parts[] = (string) $item;
				}
			}
			$raw = implode( "\n", $parts );
		} elseif ( is_scalar( $inputs ) ) {
			$raw = (string) $inputs;
		} else {
			return '';
		}
		if ( '' === $raw ) {
			return '';
		}
		$clean = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $raw );
		$plain = strip_tags( is_string( $clean ) ? $clean : $raw );
		return html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Decode valid UTF-8 scalars, filter C0/DEL/C1 controls, deduplicate, and sort ascending.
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
			$i += $step;
			if ( $cp > 0x001F && ( $cp < 0x007F || $cp > 0x009F ) ) {
				$seen[ $cp ] = true;
			}
		}

		$codepoints = array_keys( $seen );
		sort( $codepoints, SORT_NUMERIC );
		return $codepoints;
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
	 * Canonicalize text or HTML inputs into sorted unique codepoints, hex, and hash.
	 *
	 * @param string|string[] $inputs     Raw HTML/text inputs.
	 * @param bool            $strip_html True to strip HTML tags and decode entities first.
	 * @return array{codepoints:int[],count:int,text:string,hex:string,hash:string}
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
			'codepoints' => $cps,
			'count'      => count( $cps ),
			'text'       => $text,
			'hex'        => $sorted_hex,
			'hash'       => '' === $sorted_hex ? '' : hash( 'sha256', $sorted_hex ),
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
