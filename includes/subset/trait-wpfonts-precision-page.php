<?php
/**
 * Full-page precision subset scope helpers and compact delta-varint (`c=`) codec.
 *
 * Bit-exact parity with `windfonts-subsetd::canonical::encode_compact_codepoints`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Precision_Page_Trait {

	/**
	 * Encode sorted strictly-increasing codepoints as unsigned LEB128 deltas + base64url (no pad).
	 *
	 * @since 1.3.0
	 *
	 * @param int[] $codepoints Sorted unique Unicode scalar values.
	 * @return string
	 */
	public static function encode_compact_codepoints( array $codepoints ) {
		$raw  = '';
		$prev = 0;
		foreach ( $codepoints as $cp ) {
			$cp = (int) $cp;
			if ( $cp <= $prev ) {
				continue;
			}
			$delta = $cp - $prev;
			do {
				$byte   = $delta & 0x7F;
				$delta >>= 7;
				if ( $delta > 0 ) {
					$byte |= 0x80;
				}
				$raw .= chr( $byte );
			} while ( $delta > 0 );
			$prev = $cp;
		}
		if ( '' === $raw ) {
			return '';
		}
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Compact URL-safe varint transport matching windfonts-subsetd.
	}

	/**
	 * Normalize precision subset scope (`headings` or `page`).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $scope Raw scope value.
	 * @return string
	 */
	public static function clean_scope( $scope ) {
		return 'page' === strtolower( trim( (string) $scope ) ) ? 'page' : 'headings';
	}

	/**
	 * Maximum unique codepoints permitted for a given precision subset scope.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $scope Scope identifier (`headings` or `page`).
	 * @return int
	 */
	public static function max_chars_for_scope( $scope ) {
		return 'page' === self::clean_scope( $scope ) ? WPFonts_Precision_Subset::MAX_PAGE_UNIQUE_CHARS : WPFonts_Precision_Subset::MAX_UNIQUE_CHARS;
	}

	/**
	 * Collect full-page readable texts (site title, post title, and cleaned article body).
	 *
	 * Strips script, style, comments, `#wpadminbar`, noscript, template, and svg so logged-in
	 * editors and anonymous visitors generate identical cache keys.
	 *
	 * @since 1.3.0
	 *
	 * @param string $html Post and template HTML.
	 * @return string[]
	 */
	public static function collect_page_texts( $html = '' ) {
		$texts = array();
		if ( function_exists( 'get_bloginfo' ) ) {
			$texts[] = (string) get_bloginfo( 'name' );
		}
		if ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_the_title' ) ) {
			$texts[] = (string) get_the_title();
		}
		if ( is_string( $html ) && '' !== $html ) {
			$clean = self::strip_non_content_blocks( $html );
			if ( '' !== $clean ) {
				$texts[] = $clean;
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpfonts_precision_subset_page_texts', $texts, $html );
			if ( is_array( $filtered ) ) {
				$texts = $filtered;
			}
		}
		return $texts;
	}
}
