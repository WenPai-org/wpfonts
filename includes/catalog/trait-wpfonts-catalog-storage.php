<?php
/**
 * WPFonts Catalog snapshot filesystem persistence and non-autoloaded option fallback.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Catalog_Storage_Trait {

	/**
	 * Read and clean the snapshot from disk, or from the non-autoloaded fallback option.
	 *
	 * @return array{updated_at:int,fonts:array<int,array{name:string,fontFamily:string}>}|null
	 */
	private static function load_snapshot() {
		$path = self::snapshot_path();
		if ( '' !== $path && is_readable( $path ) ) {
			$parsed = self::parse_stored_snapshot( self::read_file( $path ) );
			if ( null !== $parsed ) {
				return $parsed;
			}
		}

		if ( function_exists( 'get_option' ) ) {
			$fallback = get_option( self::SNAPSHOT_OPTION, '' );
			if ( is_string( $fallback ) && '' !== $fallback ) {
				return self::parse_stored_snapshot( $fallback );
			}
			if ( is_array( $fallback ) ) {
				return self::parse_stored_snapshot( $fallback );
			}
		}

		return null;
	}

	/**
	 * Validate and clean decoded snapshot JSON from disk or option fallback.
	 *
	 * @param string|array $raw Raw JSON string or decoded array.
	 * @return array{updated_at:int,fonts:array<int,array{name:string,fontFamily:string}>}|null
	 */
	private static function parse_stored_snapshot( $raw ) {
		if ( is_string( $raw ) ) {
			if ( '' === $raw ) {
				return null;
			}
			$json = json_decode( $raw, true );
		} elseif ( is_array( $raw ) ) {
			$json = $raw;
		} else {
			return null;
		}

		if ( ! is_array( $json ) || ! isset( $json['fonts'] ) || ! is_array( $json['fonts'] ) ) {
			return null;
		}
		$fonts = self::rows_from_stored( $json['fonts'] );
		if ( array() === $fonts ) {
			return null;
		}
		return array(
			'updated_at' => isset( $json['updated_at'] ) ? (int) $json['updated_at'] : 0,
			'fonts'      => $fonts,
		);
	}

	/**
	 * Write the snapshot atomically to disk, or fall back to a non-autoloaded option when uploads are unwritable.
	 *
	 * @param array<int,array{name:string,fontFamily:string}> $fonts Clean rows.
	 * @return int|false
	 */
	private static function save_snapshot( array $fonts ) {
		if ( array() === $fonts || ! function_exists( 'wp_json_encode' ) ) {
			return false;
		}
		$updated = self::now();
		$payload = array(
			'updated_at' => $updated,
			'fonts'      => array_values( $fonts ),
		);
		$flags   = JSON_UNESCAPED_UNICODE;
		if ( defined( 'JSON_UNESCAPED_SLASHES' ) ) {
			$flags |= JSON_UNESCAPED_SLASHES;
		}
		$json = wp_json_encode( $payload, $flags );
		if ( ! is_string( $json ) || '' === $json ) {
			return false;
		}

		$path = self::snapshot_path();
		if ( '' !== $path && self::ensure_dir( dirname( $path ) ) ) {
			$tmp = $path . '.tmp';
			if ( self::put_file( $tmp, $json . "\n" ) ) {
				if ( self::replace_file( $tmp, $path ) ) {
					self::delete_stored_option( self::SNAPSHOT_OPTION );
					return $updated;
				}
				self::delete_file( $tmp );
			}
		}

		if ( self::write_non_autoload_option( self::SNAPSHOT_OPTION, $json ) ) {
			return $updated;
		}

		return false;
	}

	/**
	 * Persist an option with autoload disabled ('no' / false), handling identical-value updates cleanly.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Option value.
	 * @return bool
	 */
	private static function write_non_autoload_option( $name, $value ) {
		if ( function_exists( 'get_option' ) && function_exists( 'add_option' ) && false === get_option( $name, false ) ) {
			if ( add_option( $name, $value, '', 'no' ) ) {
				return true;
			}
		}
		if ( function_exists( 'update_option' ) ) {
			if ( update_option( $name, $value, false ) ) {
				return true;
			}
			if ( function_exists( 'get_option' ) && get_option( $name, null ) === $value ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove an option when WordPress options API is available.
	 *
	 * @param string $name Option name.
	 * @return void
	 */
	private static function delete_stored_option( $name ) {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( $name );
		}
	}

	/**
	 * Remove a transient cleanly, falling back to zeroing when delete_transient is absent in bare CLI stubs.
	 *
	 * @param string $name Transient key.
	 * @return void
	 */
	private static function delete_stored_transient( $name ) {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $name );
			return;
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $name, 0, 1 );
		}
	}

	/**
	 * Create the uploads subdirectory when missing.
	 *
	 * @param string $dir Directory.
	 * @return bool
	 */
	private static function ensure_dir( $dir ) {
		if ( is_dir( $dir ) ) {
			return is_writable( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Local uploads check before atomic write.
		}
		if ( function_exists( 'wp_mkdir_p' ) ) {
			return (bool) wp_mkdir_p( $dir );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.PHP.NoSilencedErrors.Discouraged -- CLI tests have no wp_mkdir_p(); silence read-only FS warnings.
		return @mkdir( $dir, 0755, true );
	}

	/**
	 * Read a local file.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function read_file( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Local snapshot only.
		$raw = @file_get_contents( $path );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Write a local file.
	 *
	 * @param string $path     Path.
	 * @param string $contents Body.
	 * @return bool
	 */
	private static function put_file( $path, $contents ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Local snapshot only; falls back to WP option when unwritable.
		return false !== @file_put_contents( $path, $contents, LOCK_EX );
	}

	/**
	 * Replace the snapshot with the temp file.
	 *
	 * @param string $from Temp path.
	 * @param string $to   Snapshot path.
	 * @return bool
	 */
	private static function replace_file( $from, $to ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename,WordPress.PHP.NoSilencedErrors.Discouraged -- Atomic replace in same uploads directory.
		return @rename( $from, $to );
	}

	/**
	 * Remove a temp file.
	 *
	 * @param string $path Path.
	 * @return void
	 */
	private static function delete_file( $path ) {
		if ( ! is_file( $path ) ) {
			return;
		}
		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $path );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- CLI tests have no wp_delete_file().
		@unlink( $path );
	}
}
