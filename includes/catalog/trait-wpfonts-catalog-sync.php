<?php
/**
 * WPFonts Catalog remote fetching and snapshot filesystem persistence.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Catalog_Sync_Trait {

	/**
	 * Whether this request must not touch the snapshot or the directory.
	 *
	 * @return bool
	 */
	private static function denied() {
		if ( function_exists( 'is_admin' ) && ! is_admin() ) {
			return true;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * True when a non-manual refresh is allowed to call the directory.
	 *
	 * @return bool
	 */
	private static function cron_context() {
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		return false;
	}

	/**
	 * Whether an interval is about thirty days.
	 *
	 * @param int $interval Seconds.
	 * @return bool
	 */
	private static function interval_is_monthly( $interval ) {
		$interval = (int) $interval;
		$min      = 28 * 86400;
		$max      = 32 * 86400;
		return $interval >= $min && $interval <= $max;
	}

	/**
	 * Pull every page. One failed page discards the partial list.
	 *
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function fetch_all() {
		$page       = 1;
		$page_total = 1;
		$fonts      = array();
		$seen       = array();
		$key        = '';

		do {
			$result = self::fetch_page( $page, $key );
			if ( ! empty( $result['authed'] ) ) {
				$key = self::api_key();
			}
			if ( empty( $result['ok'] ) ) {
				$result['fonts'] = array();
				return $result;
			}
			foreach ( $result['fonts'] as $row ) {
				if ( isset( $seen[ $row['fontFamily'] ] ) ) {
					continue;
				}
				$seen[ $row['fontFamily'] ] = true;
				$fonts[]                    = $row;
			}
			$page_total = isset( $result['pageTotal'] ) ? (int) $result['pageTotal'] : 0;
			if ( $page_total < 1 ) {
				break;
			}
			if ( $page >= self::MAX_PAGES && $page < $page_total ) {
				return self::failed( $page, 0 );
			}
			++$page;
		} while ( $page <= $page_total );

		if ( array() === $fonts ) {
			return self::failed( 1, 200 );
		}

		return array(
			'ok'         => true,
			'fonts'      => $fonts,
			'page'       => 1,
			'pageTotal'  => 1,
			'total'      => count( $fonts ),
			'code'       => 200,
			'cached'     => false,
			'cooling'    => false,
			'stale'      => false,
			'updated_at' => 0,
		);
	}

	/**
	 * One page. An empty key tries anonymous first, then the saved key on 401.
	 *
	 * @param int    $page Page number.
	 * @param string $key  API key, or empty to try anonymous first.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int,authed?:bool}
	 */
	private static function fetch_page( $page, $key ) {
		if ( '' !== $key ) {
			$result           = self::remote( $page, $key );
			$result['authed'] = true;
			return $result;
		}
		$first           = self::remote( $page, '' );
		$first['authed'] = false;
		if ( ! empty( $first['ok'] ) || 401 !== (int) $first['code'] ) {
			return $first;
		}
		$saved = self::api_key();
		if ( '' === $saved ) {
			return $first;
		}
		$second           = self::remote( $page, $saved );
		$second['authed'] = ! empty( $second['ok'] );
		return $second;
	}

	/**
	 * One HTTP GET. Requests this page of published fonts. The key is a header, never part of the URL.
	 *
	 * @param int    $page Page number.
	 * @param string $key  API key, or empty for an anonymous read.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function remote( $page, $key ) {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return self::failed( $page, 0 );
		}
		$url     = add_query_arg(
			array(
				'page'   => $page,
				'status' => self::FONTS_STATUS,
			),
			self::FONTS_URL
		);
		$headers = array(
			'Accept' => 'application/json',
		);
		if ( '' !== $key ) {
			$headers['X-API-Key'] = $key;
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => 2097152,
				'headers'             => $headers,
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::failed( $page, 0 );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return self::failed( $page, $code );
		}
		$parsed = self::parse_body( (string) wp_remote_retrieve_body( $response ) );
		if ( empty( $parsed['ok'] ) ) {
			$parsed['page'] = self::page_number( $page );
			$parsed['code'] = $code;
		}
		return $parsed;
	}

	/**
	 * Saved API key, or empty. Not written into the snapshot or the URL.
	 *
	 * @return string
	 */
	private static function api_key() {
		if ( ! class_exists( 'WPFonts_Settings', false ) ) {
			return '';
		}
		$key = WPFonts_Settings::api_key();
		return is_string( $key ) ? $key : '';
	}

	/**
	 * Keep the previous snapshot after a failed pull.
	 *
	 * @param array $failed Failed pull.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function keep_or_fail( array $failed ) {
		$existing = self::load_snapshot();
		if ( null === $existing ) {
			$failed['fonts'] = array();
			return self::normalize( $failed );
		}
		return self::payload_from_snapshot(
			$existing,
			array(
				'cached' => true,
				'stale'  => true,
				'code'   => isset( $failed['code'] ) ? (int) $failed['code'] : 0,
			)
		);
	}

	/**
	 * Cooldown response. No directory request.
	 *
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function cooled() {
		$existing = self::load_snapshot();
		if ( null === $existing ) {
			$failed            = self::failed();
			$failed['cooling'] = true;
			return $failed;
		}
		return self::payload_from_snapshot(
			$existing,
			array(
				'cached'  => true,
				'cooling' => true,
			)
		);
	}

	/**
	 * Read and clean the snapshot. Null when there is no usable file.
	 *
	 * @return array{updated_at:int,fonts:array<int,array{name:string,fontFamily:string}>}|null
	 */
	private static function load_snapshot() {
		$path = self::snapshot_path();
		if ( '' === $path || ! is_readable( $path ) ) {
			return null;
		}
		$raw = self::read_file( $path );
		if ( '' === $raw ) {
			return null;
		}
		$json = json_decode( $raw, true );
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
	 * Write the snapshot atomically. Returns the unix time, or false.
	 *
	 * @param array<int,array{name:string,fontFamily:string}> $fonts Clean rows.
	 * @return int|false
	 */
	private static function save_snapshot( array $fonts ) {
		$path = self::snapshot_path();
		if ( '' === $path || array() === $fonts || ! function_exists( 'wp_json_encode' ) ) {
			return false;
		}
		$dir = dirname( $path );
		if ( ! self::ensure_dir( $dir ) ) {
			return false;
		}
		$updated = time();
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
		$tmp = $path . '.tmp';
		if ( ! self::put_file( $tmp, $json . "\n" ) ) {
			return false;
		}
		if ( ! self::replace_file( $tmp, $path ) ) {
			self::delete_file( $tmp );
			return false;
		}
		return $updated;
	}

	/**
	 * Create the uploads subdirectory.
	 *
	 * @param string $dir Directory.
	 * @return bool
	 */
	private static function ensure_dir( $dir ) {
		if ( is_dir( $dir ) ) {
			return true;
		}
		if ( function_exists( 'wp_mkdir_p' ) ) {
			return (bool) wp_mkdir_p( $dir );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- CLI tests have no wp_mkdir_p().
		return mkdir( $dir, 0755, true );
	}

	/**
	 * Read a local file.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function read_file( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local snapshot only. WP_Filesystem may prompt for FTP during cron.
		$raw = file_get_contents( $path );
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
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local snapshot only. WP_Filesystem may prompt for FTP during cron.
		return false !== file_put_contents( $path, $contents, LOCK_EX );
	}

	/**
	 * Replace the snapshot with the temp file.
	 *
	 * @param string $from Temp path.
	 * @param string $to   Snapshot path.
	 * @return bool
	 */
	private static function replace_file( $from, $to ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replace in the same uploads directory.
		return rename( $from, $to );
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
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- CLI tests have no wp_delete_file().
		unlink( $path );
	}
}
