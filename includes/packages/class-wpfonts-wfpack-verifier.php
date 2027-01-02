<?php
/**
 * 14-point O(1)-memory streaming security & integrity verifier for wfpack/v1.3 archives and installed dirs.
 *
 * Streams entries via ZipArchive::getStream() + incremental hash_init('sha256') so even 80 MiB multi-weight
 * variable font packages verify and unpack in < 2 MiB constant RAM on 128 MB shared hosts.
 * Never enables `.wfpack` in WordPress global `upload_mimes`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Verifier', false ) ) {

	/**
	 * Validates .wfpack archives and installed package directories against wfpack/v1.3.
	 */
	final class WPFonts_Wfpack_Verifier {

		const MAX_ARCHIVE_BYTES  = 83886080;  // 80 MiB.
		const MAX_EXPANDED_BYTES = 125829120; // 120 MiB.
		const MAX_FILES          = 4000;
		const MAX_TEXT_RATIO     = 50.0;
		const STREAM_CHUNK_BYTES = 65536;
		const BRAND_LINES        = array(
			'windfonts_original' => '文风原创',
			'wenfengyun_series'  => '文风云系列',
			'third_party_open'   => '收录开源',
		);

		public static function has_zip_magic( $path ) {
			$fh = @fopen( (string) $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ! is_resource( $fh ) ) {
				return false;
			}
			$head = fread( $fh, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return "PK\x03\x04" === $head;
		}

		public static function archive_has_wfpack_manifest( $path ) {
			if ( ! class_exists( 'ZipArchive' ) || ! self::has_zip_magic( $path ) ) {
				return false;
			}
			$zip = new ZipArchive();
			if ( true !== $zip->open( (string) $path ) ) {
				return false;
			}
			$found = false;
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$name = str_replace( '\\', '/', (string) $zip->getNameIndex( $i ) );
				if ( 'windfonts.manifest.json' === strtolower( basename( $name ) ) ) {
					$found = true;
					break;
				}
			}
			$zip->close();
			return $found;
		}

		/**
		 * Verify and optionally extract a `.wfpack` archive in O(1) streaming memory.
		 *
		 * @param string     $path     Archive file path.
		 * @param string     $dest_dir Optional target directory (empty = verify only).
		 * @param array|null $key_doc  Optional keyring override.
		 * @return array<string, mixed>|\WP_Error
		 */
		public static function inspect_and_extract( $path, $dest_dir = '', $key_doc = null ) {
			$path = (string) $path;
			if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$size = filesize( $path );
			if ( false === $size || $size < 22 ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			if ( $size > self::MAX_ARCHIVE_BYTES ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::TOO_LARGE );
			}
			if ( ! self::has_zip_magic( $path ) || ! class_exists( 'ZipArchive' ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$eocd_err = WPFonts_Wfpack_Tail::check_eocd_strict_file( $path );
			if ( is_wp_error( $eocd_err ) ) {
				return $eocd_err;
			}
			$zip = new ZipArchive();
			if ( true !== $zip->open( $path ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}

			$entries = self::scan_zip_entries( $zip );
			if ( is_wp_error( $entries ) ) {
				$zip->close();
				return $entries;
			}
			$rel_map = WPFonts_Wfpack_Checks::strip_single_root( $entries );
			if ( is_wp_error( $rel_map ) ) {
				$zip->close();
				return $rel_map;
			}
			if ( ! isset( $rel_map['windfonts.manifest.json'] ) ) {
				$zip->close();
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::NOT_FONT_PACK );
			}
			$manifest_raw = (string) $zip->getFromIndex( $rel_map['windfonts.manifest.json']['index'] );
			$manifest     = json_decode( $manifest_raw, true );
			if ( ! is_array( $manifest ) ) {
				$zip->close();
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::NOT_FONT_PACK );
			}
			$fmt = isset( $manifest['format'] ) ? (string) $manifest['format'] : '';
			if ( 0 !== strpos( $fmt, 'wfpack/v1' ) ) {
				$zip->close();
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSUPPORTED_FORMAT );
			}
			if ( WPFonts_Wfpack_Checks::contains_secret_key( $manifest ) ) {
				$zip->close();
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::SECRET_REFUSED );
			}
			if ( ! WPFonts_Wfpack_Checks::axes_are_valid( $manifest ) ) {
				$zip->close();
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
			}
			if ( ! isset( $rel_map['windfonts.sig'] ) ) {
				$zip->close();
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::SIG_INVALID );
			}
			$sig_env = json_decode( (string) $zip->getFromIndex( $rel_map['windfonts.sig']['index'] ), true );
			$sig_res = WPFonts_Wfpack_Keys::verify_signature( $manifest_raw, $sig_env, $key_doc );
			if ( empty( $sig_res['ok'] ) ) {
				$zip->close();
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::SIG_INVALID );
			}

			// Stream every entry one-by-one into incremental SHA-256 (and optional staging directory): O(1) RAM!
			$hashes_map     = array();
			$css_text       = '';
			$fonts_css_text = '';
			$dest_clean    = rtrim( str_replace( '\\', '/', (string) $dest_dir ), '/' );
			$written_files = array();
			foreach ( $rel_map as $rel => $meta ) {
				$need_text = ( 'result.css' === $rel || 'fonts.css' === $rel );
				$target    = '' !== $dest_clean ? ( $dest_clean . '/' . $rel ) : '';
				$streamed  = self::stream_zip_entry( $zip, $meta['name'], $target, $need_text );
				if ( is_wp_error( $streamed ) ) {
					$zip->close();
					self::cleanup_files( $written_files );
					return $streamed;
				}
				if ( '' !== $target ) {
					$written_files[] = $target;
				}
				$hashes_map[ $rel ] = array( 'bytes' => $streamed['bytes'], 'sha256' => $streamed['sha256'] );
				if ( 'result.css' === $rel ) {
					$css_text = $streamed['text'];
				} elseif ( 'fonts.css' === $rel ) {
					$fonts_css_text = $streamed['text'];
				}
			}
			$zip->close();

			$integrity_err = WPFonts_Wfpack_Checks::verify_hashes_map( $manifest, $hashes_map, $css_text, $fonts_css_text );
			if ( is_wp_error( $integrity_err ) ) {
				self::cleanup_files( $written_files );
				return $integrity_err;
			}

			$pack_sha = hash_file( 'sha256', $path );
			$pack_hex = is_string( $pack_sha ) ? $pack_sha : '';
			return array(
				'ok'          => true,
				'format'      => $fmt,
				'manifest'    => $manifest,
				'sig_status'  => (string) $sig_res['status'],
				'sig_message' => (string) $sig_res['message'],
				'key_id'      => (string) $sig_res['key_id'],
				'pack_sha256' => $pack_hex,
				'files'       => array_keys( $hashes_map ),
				'css_rel'     => 'result.css',
				'css_text'    => $css_text,
				'metadata'    => self::extract_row_metadata( $manifest, $sig_res, $pack_hex ),
			);
		}

		/**
		 * Re-verify an installed package directory in O(1) memory using hash_file('sha256', ...).
		 *
		 * @param string     $dir     Installed package directory.
		 * @param array|null $key_doc Optional keyring override.
		 * @return array<string, mixed>
		 */
		public static function verify_installed_dir( $dir, $key_doc = null ) {
			$dir = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
			if ( '' === $dir || ! is_dir( $dir ) ) {
				return array( 'ok' => false, 'code' => WPFonts_Wfpack_Errors::BAD_ARCHIVE, 'message' => WPFonts_Wfpack_Errors::message( WPFonts_Wfpack_Errors::BAD_ARCHIVE ), 'sig_status' => 'missing', 'slices_checked' => 0 );
			}
			$manifest_path = $dir . '/windfonts.manifest.json';
			if ( ! is_file( $manifest_path ) ) {
				$legacy_msg = function_exists( '__' )
					? __( '旧版未签名字体包（无官方清单，仅基础文件检查）。', 'wpfonts' )
					: '旧版未签名字体包（无官方清单，仅基础文件检查）。';
				return array( 'ok' => true, 'code' => 'LEGACY_OK', 'message' => $legacy_msg, 'sig_status' => 'legacy_unsigned', 'slices_checked' => 0 );
			}
			$manifest_raw = (string) file_get_contents( $manifest_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$manifest     = json_decode( $manifest_raw, true );
			$sig_path     = $dir . '/windfonts.sig';
			$sig_env      = is_file( $sig_path ) ? json_decode( (string) file_get_contents( $sig_path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! is_array( $manifest ) ) {
				return array( 'ok' => false, 'code' => WPFonts_Wfpack_Errors::NOT_FONT_PACK, 'message' => WPFonts_Wfpack_Errors::message( WPFonts_Wfpack_Errors::NOT_FONT_PACK ), 'sig_status' => 'invalid', 'slices_checked' => 0 );
			}
			$sig_res = WPFonts_Wfpack_Keys::verify_signature( $manifest_raw, $sig_env, $key_doc );
			if ( empty( $sig_res['ok'] ) ) {
				return array( 'ok' => false, 'code' => WPFonts_Wfpack_Errors::SIG_INVALID, 'message' => WPFonts_Wfpack_Errors::message( WPFonts_Wfpack_Errors::SIG_INVALID ), 'sig_status' => (string) $sig_res['status'], 'slices_checked' => 0 );
			}
			$hashes_map = array();
			$it         = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $fi ) {
				if ( ! $fi->isFile() ) {
					continue;
				}
				$p   = $fi->getPathname();
				$rel = str_replace( '\\', '/', substr( $p, strlen( $dir ) + 1 ) );
				if ( 'local.css' === $rel ) {
					continue;
				}
				$hashes_map[ $rel ] = array(
					'bytes'  => (int) $fi->getSize(),
					'sha256' => (string) hash_file( 'sha256', $p ),
				);
			}
			$css_text       = is_file( $dir . '/result.css' ) ? (string) file_get_contents( $dir . '/result.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$fonts_css_text = is_file( $dir . '/fonts.css' ) ? (string) file_get_contents( $dir . '/fonts.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$err            = WPFonts_Wfpack_Checks::verify_hashes_map( $manifest, $hashes_map, $css_text, $fonts_css_text );
			if ( is_wp_error( $err ) ) {
				$code    = $err->get_error_message();
				$edata   = method_exists( $err, 'get_error_data' ) ? $err->get_error_data() : array();
				$missing = is_array( $edata ) && isset( $edata['missing'] ) ? (int) $edata['missing'] : 0;
				return array( 'ok' => false, 'code' => $code, 'message' => WPFonts_Wfpack_Errors::message( $code, $missing ), 'sig_status' => (string) $sig_res['status'], 'slices_checked' => 0 );
			}
			$count  = isset( $manifest['integrity']['slices'] ) && is_array( $manifest['integrity']['slices'] ) ? count( $manifest['integrity']['slices'] ) : 0;
			$ok_tpl = function_exists( '__' ) ? __( '校验通过：签名有效，%d 个分片完整一致。', 'wpfonts' ) : '校验通过：签名有效，%d 个分片完整一致。';
			return array( 'ok' => true, 'code' => 'OK', 'message' => '' !== $sig_res['message'] ? $sig_res['message'] : sprintf( $ok_tpl, $count ), 'sig_status' => (string) $sig_res['status'], 'slices_checked' => $count );
		}

		public static function extract_row_metadata( array $manifest, array $sig_res, $pack_sha256 ) {
			$fam        = isset( $manifest['family'] ) && is_array( $manifest['family'] ) ? $manifest['family'] : array();
			$typ        = isset( $manifest['typography'] ) && is_array( $manifest['typography'] ) ? $manifest['typography'] : array();
			$signer     = isset( $manifest['signer'] ) && is_array( $manifest['signer'] ) ? $manifest['signer'] : array();
			$integ      = isset( $manifest['integrity'] ) && is_array( $manifest['integrity'] ) ? $manifest['integrity'] : array();
			$brand_line = isset( $fam['brand_line'] ) && isset( self::BRAND_LINES[ $fam['brand_line'] ] ) ? (string) $fam['brand_line'] : 'third_party_open';
			return array(
				'format'           => isset( $manifest['format'] ) ? (string) $manifest['format'] : 'wfpack/v1',
				'spec_revision'    => isset( $manifest['spec_revision'] ) ? (string) $manifest['spec_revision'] : '1.2',
				'version'          => isset( $manifest['version'] ) ? (string) $manifest['version'] : '',
				'pack_sha256'      => (string) $pack_sha256,
				'merkle_root'      => isset( $integ['merkle_root'] ) ? (string) $integ['merkle_root'] : '',
				'issuer_domain'    => isset( $signer['issuer_domain'] ) ? (string) $signer['issuer_domain'] : 'wenfeng.org',
				'brand_line'       => $brand_line,
				'brand_line_label' => self::BRAND_LINES[ $brand_line ],
				'upstream_lineage' => isset( $fam['upstream_lineage'] ) && is_array( $fam['upstream_lineage'] ) ? $fam['upstream_lineage'] : null,
				'is_variable'      => ! empty( $typ['is_variable'] ),
				'axes'             => isset( $typ['axes'] ) && is_array( $typ['axes'] ) ? $typ['axes'] : array(),
				'pinned_axes'      => isset( $typ['pinned_axes'] ) && is_array( $typ['pinned_axes'] ) ? $typ['pinned_axes'] : array(),
				'metric_override'  => isset( $typ['metric_override'] ) && is_array( $typ['metric_override'] ) ? $typ['metric_override'] : array(),
				'windtype_ready'   => isset( $typ['windtype_ready'] ) && is_array( $typ['windtype_ready'] ) ? $typ['windtype_ready'] : array(),
				'sig_status'       => (string) $sig_res['status'],
				'signer_key_id'    => (string) $sig_res['key_id'],
				'catalog_token'    => isset( $fam['catalog_token'] ) ? (string) $fam['catalog_token'] : '',
				'display_zh'       => isset( $fam['display_zh'] ) ? (string) $fam['display_zh'] : '',
			);
		}

		private static function scan_zip_entries( ZipArchive $zip ) {
			$entries    = array();
			$seen_exact = array();
			$seen_lower = array();
			$expanded   = 0;
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$stat = $zip->statIndex( $i );
				if ( ! is_array( $stat ) || ! isset( $stat['name'] ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
				$name = (string) $stat['name'];
				if ( '/' === substr( $name, -1 ) ) {
					continue;
				}
				if ( ! empty( $stat['encryption_method'] ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
				}
				$opsys = 0;
				$attr  = 0;
				if ( method_exists( $zip, 'getExternalAttributesIndex' ) && $zip->getExternalAttributesIndex( $i, $opsys, $attr ) ) {
					if ( ZipArchive::OPSYS_UNIX === $opsys && 0120000 === ( ( $attr >> 16 ) & 0170000 ) ) {
						return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
					}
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

				$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
				if ( '' === $ext || ! in_array( $ext, WPFonts_Wfpack_Checks::ALLOWED_EXTS, true ) ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
				}
				$u_size = isset( $stat['size'] ) ? (int) $stat['size'] : 0;
				$c_size = isset( $stat['comp_size'] ) ? (int) $stat['comp_size'] : 0;
				$expanded += $u_size;
				if ( $u_size < 0 || $expanded > self::MAX_EXPANDED_BYTES || count( $entries ) >= self::MAX_FILES ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::TOO_LARGE );
				}
				if ( in_array( $ext, WPFonts_Wfpack_Checks::TEXT_EXTS, true ) && $c_size > 0 && ( $u_size / $c_size ) > self::MAX_TEXT_RATIO ) {
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::TOO_LARGE );
				}
				$entries[] = array( 'index' => $i, 'name' => $name, 'size' => $u_size );
			}
			return $entries;
		}

		/**
		 * Stream a single ZIP entry through incremental SHA-256 and optional disk write (O(1) RAM).
		 *
		 * @param ZipArchive $zip       Open archive handle.
		 * @param string     $arcname   Full archive entry name.
		 * @param string     $target    Optional output file path.
		 * @param bool       $keep_text Whether to return text buffer (CSS only).
		 * @return array{bytes:int,sha256:string,text:string}|\WP_Error
		 */
		private static function stream_zip_entry( ZipArchive $zip, $arcname, $target, $keep_text ) {
			$in = $zip->getStream( $arcname );
			if ( ! is_resource( $in ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$out = null;
			if ( '' !== $target ) {
				$parent = dirname( $target );
				if ( ! is_dir( $parent ) && ! mkdir( $parent, 0755, true ) && ! is_dir( $parent ) ) {
					fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
				$out = @fopen( $target, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
				if ( ! is_resource( $out ) ) {
					fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
			}
			$ctx   = hash_init( 'sha256' );
			$bytes = 0;
			$text  = '';
			while ( ! feof( $in ) ) {
				$chunk = fread( $in, self::STREAM_CHUNK_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				if ( false === $chunk ) {
					fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					if ( is_resource( $out ) ) { fclose( $out ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
				if ( '' === $chunk ) { continue; }
				$bytes += strlen( $chunk );
				hash_update( $ctx, $chunk );
				if ( $keep_text ) { $text .= $chunk; }
				if ( is_resource( $out ) && false === fwrite( $out, $chunk ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
				}
			}
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			if ( is_resource( $out ) ) { fclose( $out ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return array( 'bytes' => $bytes, 'sha256' => hash_final( $ctx ), 'text' => $text );
		}

		private static function cleanup_files( array $files ) {
			foreach ( $files as $f ) {
				if ( is_file( $f ) ) {
					@unlink( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
		}
	}
}
