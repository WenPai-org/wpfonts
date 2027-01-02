<?php
/**
 * WPFonts Catalog public read/refresh/schedule/bootstrap API.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Catalog_API_Trait {

	/**
	 * Read the local snapshot. This does not call the directory.
	 *
	 * `$page` remains so existing callers keep working. The snapshot is the
	 * full list, so the argument does not select a remote page.
	 *
	 * @param int    $page   Ignored for remote requests.
	 * @param string $search Optional local filter. Matched against name and fontFamily.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	public static function read( $page = 1, $search = '' ) {
		unset( $page );
		$search = self::clean_search( $search );
		if ( defined( 'WPFONTS_FIXTURE' ) && isset( $GLOBALS['wpfonts_catalog_fixture'] ) && is_array( $GLOBALS['wpfonts_catalog_fixture'] ) ) {
			$payload = self::normalize( $GLOBALS['wpfonts_catalog_fixture'] );
			if ( '' !== $search && ! empty( $payload['ok'] ) ) {
				$payload['fonts'] = self::filter_fonts( $payload['fonts'], $search );
				$payload['total'] = count( $payload['fonts'] );
			}
			return $payload;
		}
		if ( self::denied() ) {
			return self::failed();
		}
		$snapshot = self::load_snapshot();
		if ( null === $snapshot ) {
			return self::failed();
		}
		$fonts = $snapshot['fonts'];
		if ( '' !== $search ) {
			$fonts = self::filter_fonts( $fonts, $search );
		}
		return array(
			'ok'         => true,
			'fonts'      => $fonts,
			'page'       => 1,
			'pageTotal'  => 1,
			'total'      => count( $fonts ),
			'code'       => 200,
			'cached'     => true,
			'cooling'    => false,
			'stale'      => false,
			'updated_at' => $snapshot['updated_at'],
		);
	}

	/**
	 * Download the catalog (slim single-file first, paginated fallback second) and replace the snapshot.
	 *
	 * Manual calls require an admin and wait out the cooldown. Automated calls
	 * honor durable exponential failure backoff. Concurrent calls coalesce on
	 * the atomic in-flight lock.
	 *
	 * @param bool $manual True for the settings button. False for WP-Cron/CLI.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	public static function refresh( $manual = false ) {
		if ( $manual ) {
			if ( self::denied() ) {
				return self::failed();
			}
			if ( self::refresh_cooling() ) {
				return self::cooled();
			}
		} else {
			if ( ! self::cron_context() ) {
				return self::failed();
			}
			if ( self::backoff_active() ) {
				return self::keep_or_fail( self::failed() );
			}
		}

		if ( ! self::acquire_inflight_lock() ) {
			return self::cooled();
		}

		if ( $manual ) {
			self::mark_refresh();
		}

		try {
			$existing = self::load_snapshot();
			if ( ! self::shield_ready() ) {
				self::record_backoff( 0 );
				return self::keep_or_fail( self::failed(), $existing );
			}

			$fresh = self::fetch_all( $existing );
			if ( empty( $fresh['ok'] ) ) {
				self::record_backoff( isset( $fresh['code'] ) ? (int) $fresh['code'] : 0 );
				return self::keep_or_fail( $fresh, $existing );
			}

			if ( ! empty( $fresh['not_modified'] ) && null !== $existing ) {
				self::clear_backoff();
				return self::payload_from_snapshot(
					$existing,
					array(
						'cached' => true,
						'code'   => 304,
					)
				);
			}

			$updated = self::save_snapshot( $fresh['fonts'] );
			if ( ! is_int( $updated ) ) {
				self::record_backoff( 0 );
				return self::keep_or_fail( self::failed(), $existing );
			}

			if ( isset( $fresh['source'] ) && 'slim' === $fresh['source'] && ! empty( $fresh['etag'] ) ) {
				self::save_etag( (string) $fresh['etag'] );
			} else {
				self::clear_etag();
			}

			self::clear_backoff();
			unset( $fresh['etag'], $fresh['source'], $fresh['not_modified'] );
			$fresh['updated_at'] = $updated;
			return $fresh;
		} finally {
			self::release_inflight_lock();
		}
	}

	/**
	 * Parse a paginated catalog body. Public so tests can check fontFamily without HTTP.
	 *
	 * @param string $body Response body.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	public static function parse_body( $body ) {
		$empty = self::failed( 1, 0 );
		if ( ! is_string( $body ) || '' === $body ) {
			return $empty;
		}
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) || ! isset( $json['code'] ) || 200 !== (int) $json['code'] ) {
			return $empty;
		}
		$data = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array();
		$list = isset( $data['dataList'] ) && is_array( $data['dataList'] ) ? $data['dataList'] : null;
		if ( null === $list ) {
			return $empty;
		}

		$fonts = self::rows_from_api( $list );
		return array(
			'ok'         => true,
			'fonts'      => $fonts,
			'page'       => isset( $data['page'] ) ? max( 1, (int) $data['page'] ) : 1,
			'pageTotal'  => isset( $data['pageTotal'] ) ? max( 0, (int) $data['pageTotal'] ) : 0,
			'total'      => isset( $data['total'] ) ? max( 0, (int) $data['total'] ) : count( $fonts ),
			'code'       => 200,
			'cached'     => false,
			'cooling'    => false,
			'stale'      => false,
			'updated_at' => 0,
		);
	}

	/**
	 * Parse a single-file slim catalog body (array of rows, {fonts:[...]}, or {code:200,data:{dataList:[...]}}).
	 *
	 * @param string $body Decompressed JSON response body.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	public static function parse_slim_body( $body ) {
		$empty = self::failed( 1, 0 );
		if ( ! is_string( $body ) || '' === $body ) {
			return $empty;
		}
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) ) {
			return $empty;
		}

		$list = null;
		if ( isset( $json['fonts'] ) && is_array( $json['fonts'] ) ) {
			$list = $json['fonts'];
		} elseif ( isset( $json['items'] ) && is_array( $json['items'] ) ) {
			$list = $json['items'];
		} elseif ( isset( $json['code'] ) ) {
			if ( 200 !== (int) $json['code'] ) {
				return $empty;
			}
			if ( isset( $json['data']['dataList'] ) && is_array( $json['data']['dataList'] ) ) {
				$list = $json['data']['dataList'];
			} elseif ( isset( $json['data'] ) && is_array( $json['data'] ) ) {
				$list = $json['data'];
			}
		} elseif ( array() === $json || isset( $json[0] ) ) {
			$list = $json;
		}

		if ( ! is_array( $list ) || array() === $list ) {
			return $empty;
		}

		$fonts = self::rows_from_api( $list );
		if ( array() === $fonts ) {
			return $empty;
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
	 * Add the monthly schedule when WordPress does not already have one.
	 *
	 * @param array $schedules Registered schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}
		$existing = 0;
		if ( isset( $schedules['monthly'] ) && is_array( $schedules['monthly'] ) && isset( $schedules['monthly']['interval'] ) ) {
			$existing = (int) $schedules['monthly']['interval'];
		}
		if ( self::interval_is_monthly( $existing ) ) {
			return $schedules;
		}
		$schedules['monthly'] = array(
			'interval' => self::MONTH_INTERVAL,
			'display'  => 'Once a month',
		);
		return $schedules;
	}

	/**
	 * Schedule the monthly refresh and optional bootstrap in admin/cron/CLI only.
	 *
	 * Anonymous front-end requests return immediately without touching disk,
	 * options, or WP-Cron.
	 *
	 * @return void
	 */
	public static function ensure_schedule() {
		if ( ! self::schedule_context() ) {
			return;
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_clear_scheduled_hook' ) && wp_next_scheduled( 'puc_cron_check_updates-wpfonts' ) ) {
			wp_clear_scheduled_hook( 'puc_cron_check_updates-wpfonts' );
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( self::now() + self::MONTH_INTERVAL, 'monthly', self::CRON_HOOK );
		}
		self::maybe_bootstrap();
	}

	/**
	 * Schedule on activation. A missing snapshot is queued, not fetched here.
	 *
	 * @return void
	 */
	public static function activate() {
		self::ensure_schedule();
	}

	/**
	 * Remove the catalog events on deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			wp_clear_scheduled_hook( self::BOOTSTRAP_HOOK );
			wp_clear_scheduled_hook( 'puc_cron_check_updates-wpfonts' );
		}
		self::release_inflight_lock();
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function run_cron() {
		self::refresh( false );
	}

	/**
	 * Whether a readable snapshot is already stored on disk or in the fallback option.
	 *
	 * @return bool
	 */
	public static function has_snapshot() {
		return array() !== self::stored_fonts();
	}

	/**
	 * Font rows from the snapshot. Empty when no usable snapshot exists.
	 *
	 * @return array<int,array{name:string,fontFamily:string}>
	 */
	public static function stored_fonts() {
		$snapshot = self::load_snapshot();
		if ( null === $snapshot ) {
			return array();
		}
		return $snapshot['fonts'];
	}

	/**
	 * Font rows for the block editor search. At most 40 matches.
	 *
	 * @param string $search Optional local filter.
	 * @return array{fonts:array<int,array{name:string,fontFamily:string}>,total:int,truncated:bool}
	 */
	public static function editor_list( $search = '' ) {
		$fonts  = self::stored_fonts();
		$search = self::clean_search( $search );
		if ( '' !== $search ) {
			$fonts = self::filter_fonts( $fonts, $search );
		}
		$total = count( $fonts );
		$limit = 40;
		if ( $total > $limit ) {
			$fonts = array_slice( $fonts, 0, $limit );
		}
		return array(
			'fonts'     => $fonts,
			'total'     => $total,
			'truncated' => $total > $limit,
		);
	}

	/**
	 * Queue one immediate refresh when the snapshot is missing.
	 *
	 * Never runs on anonymous front-end requests, while a refresh is in flight,
	 * or while failure backoff / bootstrap debounce is active.
	 *
	 * @return void
	 */
	public static function maybe_bootstrap() {
		if ( ! self::bootstrap_context() ) {
			return;
		}
		if ( self::is_running_catalog_hook() ) {
			return;
		}
		if ( self::has_snapshot() ) {
			return;
		}
		if ( self::is_inflight() || self::backoff_active() || self::bootstrap_debounced() ) {
			return;
		}
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}
		if ( wp_next_scheduled( self::BOOTSTRAP_HOOK ) ) {
			return;
		}
		self::mark_bootstrap_queued();
		wp_schedule_single_event( self::now(), self::BOOTSTRAP_HOOK );
	}

	/**
	 * Bootstrap cron callback. Honors existing snapshot, backoff, and in-flight mutex.
	 *
	 * @return void
	 */
	public static function run_bootstrap() {
		if ( self::has_snapshot() || self::backoff_active() || self::is_inflight() ) {
			return;
		}
		self::refresh( false );
	}

	/**
	 * Absolute snapshot path, or empty when uploads are unavailable.
	 *
	 * @return string
	 */
	public static function snapshot_path() {
		if ( defined( 'WPFONTS_CATALOG_PATH' ) ) {
			$path = WPFONTS_CATALOG_PATH;
			return is_string( $path ) ? $path : '';
		}
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return '';
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		$base = (string) $uploads['basedir'];
		if ( function_exists( 'trailingslashit' ) ) {
			return trailingslashit( $base ) . self::SNAPSHOT_RELATIVE;
		}
		return rtrim( $base, '/\\' ) . '/' . self::SNAPSHOT_RELATIVE;
	}

	/**
	 * Resolved HTTPS URL for the single-file slim catalog, or empty when disabled.
	 *
	 * @return string
	 */
	public static function slim_url() {
		$url = self::SLIM_URL;
		if ( defined( 'WPFONTS_SLIM_CATALOG_URL' ) && is_string( WPFONTS_SLIM_CATALOG_URL ) ) {
			$url = WPFONTS_SLIM_CATALOG_URL;
		}
		if ( function_exists( 'apply_filters' ) ) {
			$url = apply_filters( 'wpfonts_slim_catalog_url', $url );
		}
		if ( ! is_string( $url ) ) {
			return '';
		}
		$url = trim( $url );
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			return '';
		}
		return $url;
	}
}
