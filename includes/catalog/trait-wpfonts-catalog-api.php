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
	 * Download every catalog page and replace the snapshot.
	 *
	 * Manual calls require an admin and wait out the cooldown. Cron calls
	 * ignore the cooldown. A failure returns the previous snapshot when one
	 * exists and does not write over it.
	 *
	 * @param bool $manual True for the settings button. False for WP-Cron.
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
			self::mark_refresh();
		} elseif ( ! self::cron_context() ) {
			return self::failed();
		}

		$fresh = self::fetch_all();
		if ( empty( $fresh['ok'] ) ) {
			return self::keep_or_fail( $fresh );
		}
		$updated = self::save_snapshot( $fresh['fonts'] );
		if ( ! is_int( $updated ) ) {
			return self::keep_or_fail( self::failed() );
		}
		$fresh['updated_at'] = $updated;
		return $fresh;
	}

	/**
	 * Parse a catalog body. Public so tests can check fontFamily without HTTP.
	 *
	 * A row with a status other than published is dropped. Storefront aliases
	 * are applied, then any fontFamily that is not on the vendored allowlist
	 * is dropped. The manual family field does not use this.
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
	 * Add the monthly schedule when WordPress does not already have one.
	 *
	 * A shorter schedule under the same name is replaced so this plugin does
	 * not refresh more often than about once a month.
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
	 * Schedule the monthly refresh. Activation and later requests both call this.
	 *
	 * The monthly run waits a month. Opening settings does not fetch the directory.
	 * A site with no readable snapshot also gets one immediate bootstrap event.
	 * That event is not an HTTP call; a failed fetch cannot break this method.
	 *
	 * @return void
	 */
	public static function ensure_schedule() {
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + self::MONTH_INTERVAL, 'monthly', self::CRON_HOOK );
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
		}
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
	 * Whether a readable snapshot is already on disk.
	 *
	 * @return bool
	 */
	public static function has_snapshot() {
		return array() !== self::stored_fonts();
	}

	/**
	 * Font rows from the snapshot. Empty when the file is missing or unusable.
	 *
	 * Does not call the directory.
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
	 * Callers must already have checked that the user can edit posts.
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
	 * Safe to call on every request. It does not fetch the directory.
	 *
	 * @return void
	 */
	public static function maybe_bootstrap() {
		if ( self::has_snapshot() ) {
			return;
		}
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}
		if ( wp_next_scheduled( self::BOOTSTRAP_HOOK ) ) {
			return;
		}
		if ( function_exists( 'get_transient' ) && get_transient( self::BOOTSTRAP_LOCK ) ) {
			return;
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::BOOTSTRAP_LOCK, time(), self::BOOTSTRAP_RETRY );
		}
		wp_schedule_single_event( time(), self::BOOTSTRAP_HOOK );
	}

	/**
	 * Bootstrap cron callback. A failure leaves any good snapshot untouched.
	 *
	 * @return void
	 */
	public static function run_bootstrap() {
		if ( self::has_snapshot() ) {
			return;
		}
		self::refresh( false );
	}

	/**
	 * Absolute snapshot path, or empty when uploads are unavailable.
	 *
	 * Tests may set WPFONTS_CATALOG_PATH.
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
}
