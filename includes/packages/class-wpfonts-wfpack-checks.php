<?php
/**
 * Pure static integrity, path safety, secret-key, WCOAX axes, full archive closure, Merkle, and CSS checks for wfpack/v1.3.
 *
 * Supports O(1)-memory hash maps (`verify_hashes_map`) as well as backward-compatible content maps (`verify_contents_map`).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Checks', false ) ) {

	/**
	 * Stateless validation helpers shared by WPFonts_Wfpack_Verifier and WPFonts_Wfpack_Tail.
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
		 * Verify core hashes, 100% full archive closure, Merkle root, and CSS relative-only URLs
		 * using streaming-friendly metadata (`[ $rel => ['bytes' => int, 'sha256' => hex] ]`).
		 *
		 * @param array                                         $manifest       Decoded manifest.
		 * @param array<string, array{bytes:int,sha256:string}> $hashes_map     Precomputed file byte lengths and SHA-256 hex digests.
		 * @param string                                        $css_text       Contents of `result.css`.
		 * @param string                                        $fonts_css_text Contents of `fonts.css`.
		 * @return true|\WP_Error
		 */
		public static function verify_hashes_map( array $manifest, array $hashes_map, $css_text, $fonts_css_text ) {
			$integ   = isset( $manifest['integrity'] ) && is_array( $manifest['integrity'] ) ? $manifest['integrity'] : array();
			$allowed = array(
				'windfonts.manifest.json' => true,
				'windfonts.sig'           => true,
			);
			$core = array(
				'result.css'      => 'css_sha256',
				'fonts.css'       => 'fonts_css_sha256',
				'LICENSE.txt'     => 'license_sha256',
				'ATTRIBUTION.txt' => 'attribution_sha256',
			);
			foreach ( $core as $rel => $key ) {
				if ( ! isset( $hashes_map[ $rel ], $integ[ $key ] ) || $hashes_map[ $rel ]['sha256'] !== (string) $integ[ $key ] ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
				$allowed[ $rel ] = true;
			}
			if ( (string) $css_text !== (string) $fonts_css_text ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
			}

			$declared      = isset( $integ['slices'] ) && is_array( $integ['slices'] ) ? $integ['slices'] : array();
			$valid_slices  = array();
			$merkle_inputs = array();
			$missing       = 0;
			foreach ( $declared as $row ) {
				$rel = isset( $row['path'] ) ? (string) $row['path'] : '';
				if ( '' === $rel || ! isset( $hashes_map[ $rel ] ) ) {
					++$missing;
					continue;
				}
				$want_bytes = isset( $row['bytes'] ) ? (int) $row['bytes'] : -1;
				$want_sha   = isset( $row['sha256'] ) ? (string) $row['sha256'] : '';
				if ( (int) $hashes_map[ $rel ]['bytes'] !== $want_bytes || $hashes_map[ $rel ]['sha256'] !== $want_sha ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
				$valid_slices[ $rel ] = true;
				$allowed[ $rel ]      = true;
				$merkle_inputs[]      = array(
					'path'   => $rel,
					'sha256' => $want_sha,
				);
			}
			if ( $missing > 0 ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::INCOMPLETE_SLICE, array( 'missing' => $missing ) );
			}

			// Optional W3C IFT dual-track patches declared in manifest.
			$ift_rows = isset( $integ['ift_patches'] ) && is_array( $integ['ift_patches'] ) ? $integ['ift_patches'] : array();
			foreach ( $ift_rows as $row ) {
				$rel      = isset( $row['path'] ) ? (string) $row['path'] : '';
				$want_sha = isset( $row['sha256'] ) ? (string) $row['sha256'] : '';
				if ( '' === $rel || ! isset( $hashes_map[ $rel ] ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::INCOMPLETE_SLICE );
				}
				if ( $hashes_map[ $rel ]['sha256'] !== $want_sha ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
				$allowed[ $rel ] = true;
			}

			// 100% Full Archive Closure: reject ANY undeclared file regardless of extension.
			foreach ( array_keys( $hashes_map ) as $rel ) {
				if ( ! isset( $allowed[ $rel ] ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::INCOMPLETE_SLICE );
				}
			}

			// Verify domain-separated SHA-256 Merkle root whenever present (wfpack/v1.3).
			if ( isset( $integ['merkle_root'] ) && '' !== (string) $integ['merkle_root'] ) {
				$computed = WPFonts_Wfpack_Tail::compute_merkle_root( $merkle_inputs );
				if ( $computed !== (string) $integ['merkle_root'] ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
			}

			if ( ! self::css_urls_stay_local( (string) $css_text, $valid_slices ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
			}
			return true;
		}

		/**
		 * Backward-compatible wrapper accepting in-memory `$files_data` map.
		 *
		 * @param array                $manifest   Decoded manifest.
		 * @param array<string,string> $files_data Relative file contents.
		 * @return true|\WP_Error
		 */
		public static function verify_contents_map( array $manifest, array $files_data ) {
			$hashes = array();
			foreach ( $files_data as $rel => $blob ) {
				$hashes[ $rel ] = array(
					'bytes'  => strlen( (string) $blob ),
					'sha256' => hash( 'sha256', (string) $blob ),
				);
			}
			$css   = isset( $files_data['result.css'] ) ? (string) $files_data['result.css'] : '';
			$fonts = isset( $files_data['fonts.css'] ) ? (string) $files_data['fonts.css'] : '';
			return self::verify_hashes_map( $manifest, $hashes, $css, $fonts );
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

		/**
		 * Strip single common root directory; returns WP_Error on duplicate/colliding relative paths.
		 *
		 * @param array<int, array<string, mixed>> $entries Scanned ZIP entries.
		 * @return array<string, array<string, mixed>>|\WP_Error
		 */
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
			$lower  = array();
			foreach ( $entries as $e ) {
				$rel = '' !== $prefix ? substr( $e['name'], strlen( $prefix ) ) : $e['name'];
				$low = strtolower( $rel );
				if ( isset( $map[ $rel ] ) || isset( $lower[ $low ] ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
				}
				$map[ $rel ]   = $e;
				$lower[ $low ] = true;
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
