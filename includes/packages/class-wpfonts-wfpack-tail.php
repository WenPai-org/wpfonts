<?php
/**
 * wfpack/v1.3 low-level ZIP tail/EOCD guard, Merkle root, and 64 KiB Range parser.
 *
 * Operates strictly in O(1) memory (reads at most the final 64 KiB tail window).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Tail', false ) ) {

	/**
	 * Stateless O(1)-memory EOCD validator, Merkle root calculator, and Range tail reader.
	 */
	final class WPFonts_Wfpack_Tail {

		const RANGE_TAIL_BYTES = 65536;

		/**
		 * Domain-separated SHA-256 Merkle root matching Rust/Python/JS bit-for-bit.
		 *
		 * Leaf: SHA256(0x00 || path_utf8 || 0x00 || raw32(sha256))
		 * Node: SHA256(0x01 || left32 || right32) (odd tail duplicates left)
		 *
		 * @param array<int, array{path:string,sha256:string}> $slices Declared slices.
		 * @return string 64-char lowercase hex Merkle root.
		 */
		public static function compute_merkle_root( array $slices ) {
			if ( array() === $slices ) {
				return hash( 'sha256', '' );
			}
			usort(
				$slices,
				static function ( $a, $b ) {
					return strcmp( (string) ( $a['path'] ?? '' ), (string) ( $b['path'] ?? '' ) );
				}
			);
			$level = array();
			foreach ( $slices as $row ) {
				$path = (string) ( $row['path'] ?? '' );
				$raw  = @hex2bin( (string) ( $row['sha256'] ?? '' ) );
				if ( ! is_string( $raw ) || 32 !== strlen( $raw ) ) {
					return '';
				}
				$level[] = hash( 'sha256', "\x00" . $path . "\x00" . $raw, true );
			}
			while ( count( $level ) > 1 ) {
				$next  = array();
				$total = count( $level );
				for ( $i = 0; $i < $total; $i += 2 ) {
					$left   = $level[ $i ];
					$right  = ( $i + 1 < $total ) ? $level[ $i + 1 ] : $left;
					$next[] = hash( 'sha256', "\x01" . $left . $right, true );
				}
				$level = $next;
			}
			return bin2hex( $level[0] );
		}

		/**
		 * Verify strict ZIP EOCD closure in O(1) memory (zero trailing polyglot bytes, zero archive comment).
		 *
		 * @param string $path Archive file path.
		 * @return true|\WP_Error
		 */
		public static function check_eocd_strict_file( $path ) {
			$size = is_file( $path ) ? filesize( $path ) : false;
			if ( false === $size || $size < 22 ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$fh = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ! is_resource( $fh ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$read_len = min( 65557, (int) $size );
			fseek( $fh, (int) $size - $read_len );
			$tail = (string) fread( $fh, $read_len ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return self::check_eocd_strict_tail( $tail );
		}

		/**
		 * Verify strict EOCD at the exact end of a tail buffer (rejects trailing bytes and comments).
		 *
		 * @param string $tail Final bytes of archive (<= 65557 B).
		 * @return true|\WP_Error
		 */
		public static function check_eocd_strict_tail( $tail ) {
			$len = strlen( $tail );
			if ( $len < 22 ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$eocd = $len - 22;
			if ( "PK\x05\x06" === substr( $tail, $eocd, 4 ) ) {
				$hdr = unpack( 'vcomment', substr( $tail, $eocd + 20, 2 ) );
				if ( ! is_array( $hdr ) || 0 !== (int) $hdr['comment'] ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
				}
				return true;
			}
			for ( $i = $eocd - 1; $i >= 0; --$i ) {
				if ( "PK\x05\x06" === substr( $tail, $i, 4 ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
				}
			}
			return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
		}

		/**
		 * Extract `windfonts.manifest.json` and `windfonts.sig` purely from a 64 KiB Range tail buffer.
		 *
		 * @param string $tail       Bytes from `Range: bytes=-65536`.
		 * @param int    $total_size Total archive byte size from `Content-Range`.
		 * @return array<string, string>|\WP_Error Relative filename => decoded content.
		 */
		public static function parse_tail_range_entries( $tail, $total_size ) {
			$strict = self::check_eocd_strict_tail( $tail );
			if ( is_wp_error( $strict ) ) {
				return $strict;
			}
			$len      = strlen( $tail );
			$eocd_rel = $len - 22;
			$eocd     = unpack( 'vtotal/Vcd_size/Vcd_off', substr( $tail, $eocd_rel + 10, 10 ) );
			if ( ! is_array( $eocd ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$total_entries = (int) $eocd['total'];
			$cd_size       = (int) $eocd['cd_size'];
			$cd_off_abs    = (int) $eocd['cd_off'];
			if ( $total_entries > WPFonts_Wfpack_Verifier::MAX_FILES ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::TOO_LARGE );
			}
			$base_off = (int) $total_size - $len;
			if ( $cd_off_abs < $base_off ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$pos    = $cd_off_abs - $base_off;
			$cd_end = $pos + $cd_size;
			if ( $cd_end !== $eocd_rel ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}

			$seen_exact = array();
			$seen_lower = array();
			$out        = array();
			for ( $i = 0; $i < $total_entries; ++$i ) {
				if ( $pos + 46 > $cd_end || "PK\x01\x02" !== substr( $tail, $pos, 4 ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
				$rec = unpack(
					'vflags/vmethod/Vtime_mod/Vcrc/Vcomp/Vuncomp/vnlen/velen/vclen',
					substr( $tail, $pos + 8, 26 )
				);
				$lh_u = unpack( 'Vlh', substr( $tail, $pos + 42, 4 ) );
				if ( ! is_array( $rec ) || ! is_array( $lh_u ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
				$nlen = (int) $rec['nlen'];
				$elen = (int) $rec['elen'];
				$clen = (int) $rec['clen'];
				if ( $pos + 46 + $nlen + $elen + $clen > $cd_end ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
				$name = substr( $tail, $pos + 46, $nlen );
				$pos += 46 + $nlen + $elen + $clen;
				if ( '/' === substr( $name, -1 ) ) {
					continue;
				}
				if ( ! WPFonts_Wfpack_Checks::is_safe_zip_name( $name ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
				}
				$low = strtolower( $name );
				if ( isset( $seen_exact[ $name ] ) || isset( $seen_lower[ $low ] ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
				}
				$seen_exact[ $name ] = true;
				$seen_lower[ $low ]  = true;

				$lh_abs = (int) $lh_u['lh'];
				if ( $lh_abs < $base_off ) {
					continue;
				}
				$p = $lh_abs - $base_off;
				if ( $p + 30 > $len || "PK\x03\x04" !== substr( $tail, $p, 4 ) ) {
					continue;
				}
				$lh = unpack( 'vnlen/velen', substr( $tail, $p + 26, 4 ) );
				if ( ! is_array( $lh ) ) {
					continue;
				}
				$data_start = $p + 30 + (int) $lh['nlen'] + (int) $lh['elen'];
				$comp_sz    = (int) $rec['comp'];
				if ( $data_start + $comp_sz > $len ) {
					continue;
				}
				$raw_blob = substr( $tail, $data_start, $comp_sz );
				$method   = (int) $rec['method'];
				if ( 0 === $method ) {
					$decoded = $raw_blob;
				} elseif ( 8 === $method && function_exists( 'gzinflate' ) ) {
					$decoded = @gzinflate( $raw_blob );
				} else {
					continue;
				}
				if ( ! is_string( $decoded ) || strlen( $decoded ) !== (int) $rec['uncomp'] ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
				if ( ( crc32( $decoded ) & 0xFFFFFFFF ) !== ( (int) $rec['crc'] & 0xFFFFFFFF ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::HASH_MISMATCH );
				}
				$slash = strpos( $name, '/' );
				$rel   = false !== $slash ? substr( $name, $slash + 1 ) : $name;
				$out[ $rel ] = $decoded;
			}
			return $out;
		}
	}
}
