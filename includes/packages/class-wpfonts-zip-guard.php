<?php
/**
 * Pre-extraction ZIP security guard for legacy local font packages.
 *
 * Inspects ZipArchive metadata before `unzip_file()` touches disk, blocking path
 * traversal, dotfiles, Unix symlinks, non-allowlisted asset extensions (e.g.
 * `.html`, `.svg`, `.js`, `.user.ini`, `.php*`), and Zip Bombs.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Zip_Guard', false ) ) {

	/**
	 * Stateless pre-extraction validator for local font ZIP archives.
	 */
	final class WPFonts_Zip_Guard {

		/**
		 * Strict extension whitelist for legacy local font packages.
		 *
		 * @var string
		 */
		const ALLOWED_EXT_REGEX = '/\.(?:woff2|woff|ttf|otf|css|json|txt|md|webp|png|jpg|jpeg)$/i';

		/**
		 * Maximum allowed uncompressed/compressed ratio above 1 MiB.
		 *
		 * @var int
		 */
		const MAX_BOMB_RATIO = 100;

		/**
		 * Whether a relative file path uses safe segments, zero dotfiles, and an allowlisted extension.
		 *
		 * @param string $rel Relative file path.
		 * @return bool
		 */
		public static function is_allowed_rel( $rel ) {
			$rel = str_replace( '\\', '/', (string) $rel );
			if ( ! WPFonts_Packages::is_safe_rel( $rel ) ) {
				return false;
			}
			foreach ( explode( '/', $rel ) as $segment ) {
				if ( '' === $segment || '.' === $segment[0] ) {
					return false;
				}
			}
			return 1 === preg_match( self::ALLOWED_EXT_REGEX, $rel );
		}

		/**
		 * Inspect every entry in a ZIP archive via ZipArchive before extraction.
		 *
		 * @param string $path      Absolute archive path.
		 * @param int    $max_files Maximum file entries permitted.
		 * @param int    $max_bytes Maximum uncompressed bytes permitted.
		 * @return true|WP_Error
		 */
		public static function validate_archive( $path, $max_files, $max_bytes ) {
			if ( ! class_exists( 'ZipArchive' ) ) {
				return new WP_Error( 'wpfonts_package', 'unzip' );
			}
			$zip = new ZipArchive();
			if ( true !== $zip->open( (string) $path ) ) {
				return new WP_Error( 'wpfonts_package', 'unzip' );
			}
			$total_entries = (int) $zip->numFiles;
			if ( $total_entries < 1 || $total_entries > $max_files ) {
				$zip->close();
				return new WP_Error( 'wpfonts_package', 'contents' );
			}

			$file_count = 0;
			$total_size = 0;
			$total_comp = 0;
			$has_woff2  = false;

			for ( $i = 0; $i < $total_entries; $i++ ) {
				$stat = $zip->statIndex( $i );
				if ( ! is_array( $stat ) || ! isset( $stat['name'] ) ) {
					$zip->close();
					return new WP_Error( 'wpfonts_package', 'contents' );
				}
				$raw_name = (string) $stat['name'];
				if ( false !== strpos( $raw_name, "\0" ) || false !== strpos( $raw_name, '\\' ) ) {
					$zip->close();
					return new WP_Error( 'wpfonts_package', 'contents' );
				}
				$opsys = 0;
				$attr  = 0;
				if ( method_exists( $zip, 'getExternalAttributesIndex' ) && $zip->getExternalAttributesIndex( $i, $opsys, $attr ) ) {
					if ( ZipArchive::OPSYS_UNIX === $opsys && 0120000 === ( ( $attr >> 16 ) & 0170000 ) ) {
						$zip->close();
						return new WP_Error( 'wpfonts_package', 'contents' );
					}
				}
				if ( '/' === substr( $raw_name, -1 ) ) {
					$dir_rel = rtrim( $raw_name, '/' );
					if ( '' === $dir_rel || ! WPFonts_Packages::is_safe_rel( $dir_rel ) ) {
						$zip->close();
						return new WP_Error( 'wpfonts_package', 'contents' );
					}
					foreach ( explode( '/', $dir_rel ) as $seg ) {
						if ( '' === $seg || '.' === $seg[0] ) {
							$zip->close();
							return new WP_Error( 'wpfonts_package', 'contents' );
						}
					}
					continue;
				}
				if ( ! self::is_allowed_rel( $raw_name ) ) {
					$zip->close();
					return new WP_Error( 'wpfonts_package', 'contents' );
				}
				++$file_count;
				$entry_size = isset( $stat['size'] ) ? (int) $stat['size'] : -1;
				$entry_comp = isset( $stat['comp_size'] ) ? (int) $stat['comp_size'] : 0;
				if ( $file_count > $max_files || $entry_size < 0 || $entry_size > $max_bytes ) {
					$zip->close();
					return new WP_Error( 'wpfonts_package', 'size' );
				}
				$total_size += $entry_size;
				$total_comp += max( 0, $entry_comp );
				if (
					$total_size > $max_bytes
					|| ( $total_size > 1048576 && $total_comp > 0 && ( $total_size / $total_comp ) > self::MAX_BOMB_RATIO )
				) {
					$zip->close();
					return new WP_Error( 'wpfonts_package', 'size' );
				}
				if ( preg_match( '/\.woff2$/i', $raw_name ) ) {
					$has_woff2 = true;
				}
			}

			$zip->close();
			return $has_woff2 ? true : new WP_Error( 'wpfonts_package', 'contents' );
		}
	}
}
