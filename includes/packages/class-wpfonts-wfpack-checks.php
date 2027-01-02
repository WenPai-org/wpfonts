<?php
/**
 * Pure static integrity, path safety, secret-key, WCOAX axes, and CSS checks for wfpack/v1.2.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Checks', false ) ) {

	/**
	 * Stateless validation helpers shared by WPFonts_Wfpack_Verifier.
	 */
	final class WPFonts_Wfpack_Checks {

		const MAX_DEPTH      = 8;
		const ALLOWED_EXTS   = array( 'woff2', 'css', 'json', 'sig', 'txt' );
		const TEXT_EXTS      = array( 'css', 'json', 'sig', 'txt' );
		const ALLOWED_AXES   = array( 'wght', 'opsz', 'wdth', 'GRAD', 'YOPQ', 'ROND', 'INKT' );
		const FORBIDDEN_AXES = array( 'CNTR', 'ROUN' );
		const SECRET_KEYS    = array(
			'api_key', 'apikey', 'wpfonts_api_key', 'secret', 'token', 'authorization',
			'password', 'access_key', 'access_key_id', 'access_key_secret',
			'google_api_key', 'baidu_secret_key', 'private_key', 'priv_key',
		);

		/**
		 * Verify core hashes, bidirectional slice closure, and CSS relative-only URLs.
		 *
		 * @param array                $manifest   Decoded manifest.
		 * @param array<string,string> $files_data Relative file contents.
		 * @return true|\WP_Error
		 */
		public static function verify_contents_map( array $manifest, array $files_data ) {
			$integ = isset( $manifest['integrity'] ) && is_array( $manifest['integrity'] ) ? $manifest['integrity'] : array();
			$core  = array(
				'result.css'      => 'css_sha256',
				'fonts.css'       => 'fonts_css_sha256',
				'LICENSE.txt'     => 'license_sha256',
				'ATTRIBUTION.txt' => 'attribution_sha256',
			);
			foreach ( $core as $rel => $key ) {
				if ( ! isset( $files_data[ $rel ] ) || ! isset( $integ[ $key ] ) || hash( 'sha256', $files_data[ $rel ] ) !== (string) $integ[ $key ] ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
			}
			if ( $files_data['result.css'] !== $files_data['fonts.css'] ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
			}
			$declared = isset( $integ['slices'] ) && is_array( $integ['slices'] ) ? $integ['slices'] : array();
			$want     = array();
			$missing  = 0;
			foreach ( $declared as $row ) {
				$rel = isset( $row['path'] ) ? (string) $row['path'] : '';
				if ( '' === $rel || ! isset( $files_data[ $rel ] ) ) {
					++$missing;
					continue;
				}
				$want_bytes = isset( $row['bytes'] ) ? (int) $row['bytes'] : -1;
				$want_sha   = isset( $row['sha256'] ) ? (string) $row['sha256'] : '';
				if ( strlen( $files_data[ $rel ] ) !== $want_bytes || hash( 'sha256', $files_data[ $rel ] ) !== $want_sha ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
				$want[ $rel ] = true;
			}
			if ( $missing > 0 ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::INCOMPLETE_SLICE, array( 'missing' => $missing ) );
			}
			foreach ( array_keys( $files_data ) as $rel ) {
				if ( 0 === strpos( $rel, 'slices/' ) && preg_match( '/\.woff2$/i', $rel ) && ! isset( $want[ $rel ] ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::INCOMPLETE_SLICE );
				}
			}
			if ( ! self::css_urls_stay_local( $files_data['result.css'], $want ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
			}
			return true;
		}

		public static function is_safe_zip_name( $name ) {
			if ( '' === $name || false !== strpos( $name, "\0" ) || false !== strpos( $name, '\\' ) ) {
				return false;
			}
			if ( '/' === $name[0] || 1 === preg_match( '/^[A-Za-z]:/', $name ) || substr_count( $name, '/' ) > self::MAX_DEPTH ) {
				return false;
			}
			foreach ( explode( '/', $name ) as $part ) {
				if ( '' === $part || '.' === $part || '..' === $part ) {
					return false;
				}
			}
			return true;
		}

		public static function strip_single_root( array $entries ) {
			$tops = array();
			$all  = true;
			foreach ( $entries as $e ) {
				$pos = strpos( $e['name'], '/' );
				if ( false === $pos ) {
					$all = false;
					break;
				}
				$tops[ substr( $e['name'], 0, $pos ) ] = true;
			}
			$prefix = ( $all && 1 === count( $tops ) ) ? ( key( $tops ) . '/' ) : '';
			$map    = array();
			foreach ( $entries as $e ) {
				$rel         = '' !== $prefix ? substr( $e['name'], strlen( $prefix ) ) : $e['name'];
				$map[ $rel ] = $e;
			}
			return $map;
		}

		public static function css_urls_stay_local( $css, array $valid_slices ) {
			if ( ! preg_match_all( '/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i', (string) $css, $matches ) ) {
				return false;
			}
			foreach ( $matches[2] as $raw ) {
				$ref = trim( (string) $raw );
				$low = strtolower( $ref );
				if ( '' === $ref || 1 === preg_match( '#^(?:https?:|//|data:|[a-z][a-z0-9+.-]*:)#i', $low ) ) {
					return false;
				}
				$clean = preg_replace( '/[?#].*$/', '', $ref );
				$clean = preg_replace( '#^(?:\./)+#', '', (string) $clean );
				if ( '' === $clean || '/' === $clean[0] || false !== strpos( $clean, '\\' ) || in_array( '..', explode( '/', $clean ), true ) ) {
					return false;
				}
				if ( ! isset( $valid_slices[ $clean ] ) ) {
					return false;
				}
			}
			return true;
		}

		public static function axes_are_valid( array $manifest ) {
			$axes = isset( $manifest['typography']['axes'] ) && is_array( $manifest['typography']['axes'] ) ? $manifest['typography']['axes'] : array();
			foreach ( $axes as $axis ) {
				$tag = is_array( $axis ) && isset( $axis['tag'] ) ? (string) $axis['tag'] : '';
				if ( in_array( $tag, self::FORBIDDEN_AXES, true ) || ( '' !== $tag && ! in_array( $tag, self::ALLOWED_AXES, true ) ) ) {
					return false;
				}
			}
			return true;
		}

		public static function contains_secret_key( $node ) {
			if ( ! is_array( $node ) ) {
				return false;
			}
			foreach ( $node as $k => $v ) {
				$key = strtolower( str_replace( '-', '_', (string) $k ) );
				if ( class_exists( 'WPFonts_Transfer', false ) && WPFonts_Transfer::is_secret_field( $key ) ) {
					return true;
				}
				if ( in_array( $key, self::SECRET_KEYS, true ) ) {
					return true;
				}
				if ( 1 === preg_match( '/(^|_)(api_key|secret|password|access_key|private_key)($|_)/', $key ) ) {
					return true;
				}
				if ( is_array( $v ) && self::contains_secret_key( $v ) ) {
					return true;
				}
			}
			return false;
		}
	}
}
