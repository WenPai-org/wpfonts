<?php
/**
 * WPFonts Catalog row cleaning, allowlist shield, filtering, and normalization.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Catalog_Parse_Trait {

	/**
	 * Build the array the screen expects from a loaded snapshot.
	 *
	 * @param array{updated_at:int,fonts:array<int,array{name:string,fontFamily:string}>} $snapshot Snapshot.
	 * @param array                                                                       $flags    cached, cooling, stale, code.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function payload_from_snapshot( array $snapshot, array $flags ) {
		return array(
			'ok'         => true,
			'fonts'      => $snapshot['fonts'],
			'page'       => 1,
			'pageTotal'  => 1,
			'total'      => count( $snapshot['fonts'] ),
			'code'       => isset( $flags['code'] ) ? (int) $flags['code'] : 200,
			'cached'     => ! empty( $flags['cached'] ),
			'cooling'    => ! empty( $flags['cooling'] ),
			'stale'      => ! empty( $flags['stale'] ),
			'updated_at' => $snapshot['updated_at'],
		);
	}

	/**
	 * API or slim catalog rows to name + fontFamily. Aliases, then the storefront allowlist.
	 *
	 * @param array $rows Raw rows.
	 * @return array<int,array{name:string,fontFamily:string}>
	 */
	private static function rows_from_api( array $rows ) {
		return self::clean_rows( $rows );
	}

	/**
	 * Stored rows, cleaned again in case the file was edited.
	 *
	 * @param array $rows Stored fonts.
	 * @return array<int,array{name:string,fontFamily:string}>
	 */
	private static function rows_from_stored( array $rows ) {
		return self::clean_rows( $rows );
	}

	/**
	 * Drop unpublished rows, apply storefront aliases, then keep one row per family.
	 *
	 * Supports both `fontFamily` (paginated API / stored snapshot) and `family`
	 * (storefront slim `fonts-list.json`).
	 *
	 * @param array $rows API, slim catalog, or snapshot rows.
	 * @return array<int,array{name:string,fontFamily:string}>
	 */
	private static function clean_rows( array $rows ) {
		$fonts = array();
		$seen  = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! self::row_is_published( $row ) ) {
				continue;
			}
			$raw_family = '';
			if ( isset( $row['fontFamily'] ) && '' !== (string) $row['fontFamily'] ) {
				$raw_family = $row['fontFamily'];
			} elseif ( isset( $row['family'] ) ) {
				$raw_family = $row['family'];
			}
			$family = self::accepted_family( $raw_family );
			if ( '' === $family || isset( $seen[ $family ] ) ) {
				continue;
			}
			$seen[ $family ] = true;
			$name = self::plain_label( isset( $row['name'] ) ? $row['name'] : '' );
			if ( '' === $name ) {
				$name = $family;
			}
			$fonts[] = array(
				'name'       => $name,
				'fontFamily' => $family,
			);
		}
		return $fonts;
	}

	/**
	 * Whether a catalog row may enter the allowlist.
	 *
	 * Missing status is left to the allowlist. Archived, offline, and any
	 * other explicit status are dropped before aliases run.
	 *
	 * @param array $row API or snapshot row.
	 * @return bool
	 */
	private static function row_is_published( array $row ) {
		if ( ! array_key_exists( 'status', $row ) ) {
			return true;
		}
		$status = strtolower( trim( (string) $row['status'] ) );
		return self::FONTS_STATUS === $status;
	}

	/**
	 * fontFamily that is safe to store and to offer in the catalog picker.
	 *
	 * @param mixed $value Raw family.
	 * @return string
	 */
	private static function accepted_family( $value ) {
		$family = WPFonts_Link::token( $value, 80 );
		if ( '' === $family ) {
			return '';
		}
		$shield = self::shield();
		if ( isset( $shield['aliases'][ $family ] ) ) {
			$family = $shield['aliases'][ $family ];
		}
		if ( ! isset( $shield['families'][ $family ] ) ) {
			return '';
		}
		return $family;
	}

	/**
	 * Whether the vendored storefront allowlist loaded at least one family.
	 *
	 * Prevents downloading remote catalog pages when data/catalog-allowlist.json
	 * is missing from a broken deployment.
	 *
	 * @return bool
	 */
	private static function shield_ready() {
		$shield = self::shield();
		return ! empty( $shield['families'] );
	}

	/**
	 * Storefront families and aliases from the vendored JSON.
	 *
	 * @return array{families:array<string,bool>,aliases:array<string,string>}
	 */
	private static function shield() {
		if ( null !== self::$shield ) {
			return self::$shield;
		}
		$empty = array(
			'families' => array(),
			'aliases'  => array(),
		);
		$path = self::allowlist_path();
		if ( ! is_readable( $path ) ) {
			self::$shield = $empty;
			return self::$shield;
		}
		$json = json_decode( self::read_file( $path ), true );
		if ( ! is_array( $json ) ) {
			self::$shield = $empty;
			return self::$shield;
		}
		$families = array();
		if ( isset( $json['fonts'] ) && is_array( $json['fonts'] ) ) {
			foreach ( $json['fonts'] as $font ) {
				if ( ! is_array( $font ) ) {
					continue;
				}
				$family = WPFonts_Link::token( isset( $font['fontFamily'] ) ? $font['fontFamily'] : '', 80 );
				if ( '' === $family || 0 !== strpos( $family, 'wenfeng-' ) ) {
					continue;
				}
				$families[ $family ] = true;
			}
		}
		$aliases = array();
		if ( isset( $json['aliases'] ) && is_array( $json['aliases'] ) ) {
			foreach ( $json['aliases'] as $from => $to ) {
				$source = WPFonts_Link::token( $from, 80 );
				$target = WPFonts_Link::token( $to, 80 );
				if ( '' === $source || '' === $target || $source === $target ) {
					continue;
				}
				if ( ! isset( $families[ $target ] ) ) {
					continue;
				}
				$aliases[ $source ] = $target;
			}
		}
		self::$shield = array(
			'families' => $families,
			'aliases'  => $aliases,
		);
		return self::$shield;
	}

	/**
	 * Local name / fontFamily filter.
	 *
	 * @param array<int,array{name:string,fontFamily:string}> $fonts  Rows.
	 * @param string                                          $search Clean search.
	 * @return array<int,array{name:string,fontFamily:string}>
	 */
	private static function filter_fonts( array $fonts, $search ) {
		$out = array();
		foreach ( $fonts as $font ) {
			$name   = isset( $font['name'] ) ? (string) $font['name'] : '';
			$family = isset( $font['fontFamily'] ) ? (string) $font['fontFamily'] : '';
			if ( self::contains_text( $name, $search ) || self::contains_text( $family, $search ) ) {
				$out[] = $font;
			}
		}
		return $out;
	}

	/**
	 * Case-insensitive substring match. Chinese is matched as written.
	 *
	 * @param string $haystack Text.
	 * @param string $needle   Search.
	 * @return bool
	 */
	private static function contains_text( $haystack, $needle ) {
		if ( '' === $needle ) {
			return true;
		}
		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $haystack, $needle );
		}
		return false !== stripos( $haystack, $needle );
	}

	/**
	 * Fill keys the screen expects.
	 *
	 * @param array $payload Partial payload.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function normalize( array $payload ) {
		$fonts = array();
		if ( isset( $payload['fonts'] ) && is_array( $payload['fonts'] ) ) {
			$fonts = self::rows_from_stored( $payload['fonts'] );
		}
		$page = isset( $payload['page'] ) ? max( 1, (int) $payload['page'] ) : 1;
		return array(
			'ok'         => ! empty( $payload['ok'] ) && array() !== $fonts,
			'fonts'      => $fonts,
			'page'       => $page,
			'pageTotal'  => isset( $payload['pageTotal'] ) ? max( 0, (int) $payload['pageTotal'] ) : 0,
			'total'      => isset( $payload['total'] ) ? max( 0, (int) $payload['total'] ) : count( $fonts ),
			'code'       => isset( $payload['code'] ) ? (int) $payload['code'] : 0,
			'cached'     => ! empty( $payload['cached'] ),
			'cooling'    => ! empty( $payload['cooling'] ),
			'stale'      => ! empty( $payload['stale'] ),
			'updated_at' => isset( $payload['updated_at'] ) ? (int) $payload['updated_at'] : 0,
		);
	}

	/**
	 * Failed read. Fonts stay an empty list; callers still render the manual field.
	 *
	 * @param int $page Page number.
	 * @param int $code HTTP status, or 0 when there was no response.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function failed( $page = 1, $code = 0 ) {
		return array(
			'ok'         => false,
			'fonts'      => array(),
			'page'       => self::page_number( $page ),
			'pageTotal'  => 0,
			'total'      => 0,
			'code'       => (int) $code,
			'cached'     => false,
			'cooling'    => false,
			'stale'      => false,
			'updated_at' => 0,
		);
	}

	/**
	 * Keep a page index inside the range we are willing to request.
	 *
	 * @param mixed $page Raw page.
	 * @return int
	 */
	private static function page_number( $page ) {
		$page = (int) $page;
		if ( $page < 1 ) {
			return 1;
		}
		if ( $page > self::MAX_PAGES ) {
			return self::MAX_PAGES;
		}
		return $page;
	}

	/**
	 * Search text. Not a font token: Chinese names must survive.
	 *
	 * @param mixed $search Raw search.
	 * @return string
	 */
	private static function clean_search( $search ) {
		$search = trim( (string) $search );
		$search = preg_replace( '/[\x00-\x1F\x7F]/', '', $search );
		if ( ! is_string( $search ) ) {
			return '';
		}
		if ( function_exists( 'sanitize_text_field' ) ) {
			$search = sanitize_text_field( $search );
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $search, 0, 80 );
		}
		if ( strlen( $search ) > 80 ) {
			return substr( $search, 0, 80 );
		}
		return $search;
	}

	/**
	 * Visible font name. Tags are removed. fontFamily is handled separately.
	 *
	 * @param mixed $value Raw name.
	 * @return string
	 */
	private static function plain_label( $value ) {
		$value = trim( (string) $value );
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$value = wp_strip_all_tags( $value );
		} else {
			$value = strip_tags( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Fixture and CLI tests have no wp_strip_all_tags().
		}
		$value = preg_replace( '/\s+/u', ' ', $value );
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, 80 );
		}
		return $value;
	}

	/**
	 * Whether a manual refresh has to wait.
	 *
	 * @return bool
	 */
	private static function refresh_cooling() {
		if ( ! function_exists( 'get_transient' ) ) {
			return false;
		}
		$stamp = get_transient( self::REFRESH_KEY );
		if ( ! is_numeric( $stamp ) || (int) $stamp <= 0 ) {
			return false;
		}
		return ( self::now() - (int) $stamp ) < self::REFRESH_COOLDOWN;
	}

	/**
	 * Start the manual-refresh cooldown.
	 *
	 * @return void
	 */
	private static function mark_refresh() {
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::REFRESH_KEY, self::now(), self::REFRESH_COOLDOWN );
		}
	}
}
