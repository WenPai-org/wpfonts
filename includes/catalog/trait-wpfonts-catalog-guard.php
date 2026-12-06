<?php
/**
 * WPFonts Catalog stampede protection, atomic mutex, exponential backoff, and ETag state.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Catalog_Guard_Trait {

	/**
	 * Current unix timestamp, allowing deterministic clock advances in CLI tests.
	 *
	 * @return int
	 */
	private static function now() {
		if ( defined( 'WPFONTS_CATALOG_PATH' ) && isset( $GLOBALS['wpfonts_test_now'] ) && is_int( $GLOBALS['wpfonts_test_now'] ) && $GLOBALS['wpfonts_test_now'] > 0 ) {
			return $GLOBALS['wpfonts_test_now'];
		}
		return time();
	}

	/**
	 * Whether this request must not touch admin-only catalog reads/refreshes.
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
	 * Whether scheduling the monthly event is allowed on this request.
	 *
	 * @return bool
	 */
	private static function schedule_context() {
		return self::cron_context() || ! self::denied();
	}

	/**
	 * Whether queueing an initial bootstrap event is allowed on this request.
	 *
	 * Anonymous front-end requests and unprivileged AJAX requests return false.
	 *
	 * @return bool
	 */
	private static function bootstrap_context() {
		return self::cron_context() || ! self::denied();
	}

	/**
	 * Whether WordPress is currently inside one of the catalog cron callbacks.
	 *
	 * @return bool
	 */
	private static function is_running_catalog_hook() {
		if ( ! function_exists( 'doing_action' ) ) {
			return false;
		}
		return doing_action( self::BOOTSTRAP_HOOK ) || doing_action( self::CRON_HOOK );
	}

	/**
	 * Acquire the 5-minute atomic in-flight mutex so concurrent refreshes coalesce.
	 *
	 * @return bool True when this process acquired the lock.
	 */
	private static function acquire_inflight_lock() {
		$now = self::now();

		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && isset( $GLOBALS['wpdb']->options ) && method_exists( $GLOBALS['wpdb'], 'query' ) && method_exists( $GLOBALS['wpdb'], 'prepare' ) ) {
			$wpdb = $GLOBALS['wpdb'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic INSERT IGNORE lock matching WP_Upgrader::create_lock().
			$inserted = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'no' )",
					self::INFLIGHT_LOCK,
					(string) $now
				)
			);
			if ( $inserted ) {
				if ( function_exists( 'set_transient' ) ) {
					set_transient( self::INFLIGHT_LOCK, $now, self::INFLIGHT_TTL );
				}
				return true;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read live lock timestamp directly without stale cache.
			$existing = method_exists( $wpdb, 'get_var' ) ? $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s LIMIT 1", self::INFLIGHT_LOCK ) ) : null;
			if ( is_numeric( $existing ) && ( $now - (int) $existing ) < self::INFLIGHT_TTL ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap expired lock.
			$claimed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s",
					(string) $now,
					self::INFLIGHT_LOCK,
					(string) $existing
				)
			);
			if ( $claimed ) {
				if ( function_exists( 'set_transient' ) ) {
					set_transient( self::INFLIGHT_LOCK, $now, self::INFLIGHT_TTL );
				}
				return true;
			}
			return false;
		}

		if ( function_exists( 'add_option' ) && function_exists( 'get_option' ) ) {
			if ( add_option( self::INFLIGHT_LOCK, (string) $now, '', 'no' ) ) {
				if ( function_exists( 'set_transient' ) ) {
					set_transient( self::INFLIGHT_LOCK, $now, self::INFLIGHT_TTL );
				}
				return true;
			}
			$existing = get_option( self::INFLIGHT_LOCK, 0 );
			if ( is_numeric( $existing ) && ( $now - (int) $existing ) < self::INFLIGHT_TTL ) {
				return false;
			}
			if ( function_exists( 'update_option' ) && update_option( self::INFLIGHT_LOCK, (string) $now, false ) ) {
				if ( function_exists( 'set_transient' ) ) {
					set_transient( self::INFLIGHT_LOCK, $now, self::INFLIGHT_TTL );
				}
				return true;
			}
			return false;
		}

		if ( function_exists( 'get_transient' ) && function_exists( 'set_transient' ) ) {
			$existing = get_transient( self::INFLIGHT_LOCK );
			if ( is_numeric( $existing ) && (int) $existing > 0 && ( $now - (int) $existing ) < self::INFLIGHT_TTL ) {
				return false;
			}
			set_transient( self::INFLIGHT_LOCK, $now, self::INFLIGHT_TTL );
			return true;
		}

		return true;
	}

	/**
	 * Release the atomic in-flight mutex.
	 *
	 * @return void
	 */
	private static function release_inflight_lock() {
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && isset( $GLOBALS['wpdb']->options ) && method_exists( $GLOBALS['wpdb'], 'query' ) && method_exists( $GLOBALS['wpdb'], 'prepare' ) ) {
			$wpdb = $GLOBALS['wpdb'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release direct DB lock row.
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE `option_name` = %s", self::INFLIGHT_LOCK ) );
		}
		self::delete_stored_option( self::INFLIGHT_LOCK );
		self::delete_stored_transient( self::INFLIGHT_LOCK );
	}

	/**
	 * Whether another process currently holds a live (< 5 min) in-flight mutex.
	 *
	 * @return bool
	 */
	private static function is_inflight() {
		$now = self::now();
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && isset( $GLOBALS['wpdb']->options ) && method_exists( $GLOBALS['wpdb'], 'get_var' ) && method_exists( $GLOBALS['wpdb'], 'prepare' ) ) {
			$wpdb = $GLOBALS['wpdb'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Check live DB lock state.
			$val = $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s LIMIT 1", self::INFLIGHT_LOCK ) );
			if ( is_numeric( $val ) && (int) $val > 0 && ( $now - (int) $val ) < self::INFLIGHT_TTL ) {
				return true;
			}
		}
		if ( function_exists( 'get_option' ) ) {
			$val = get_option( self::INFLIGHT_LOCK, 0 );
			if ( is_numeric( $val ) && (int) $val > 0 && ( $now - (int) $val ) < self::INFLIGHT_TTL ) {
				return true;
			}
		}
		if ( function_exists( 'get_transient' ) ) {
			$val = get_transient( self::INFLIGHT_LOCK );
			if ( is_numeric( $val ) && (int) $val > 0 && ( $now - (int) $val ) < self::INFLIGHT_TTL ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether bootstrap queueing was already attempted within BOOTSTRAP_RETRY (1 hour).
	 *
	 * @return bool
	 */
	private static function bootstrap_debounced() {
		$now = self::now();
		if ( function_exists( 'get_transient' ) ) {
			$stamp = get_transient( self::BOOTSTRAP_LOCK );
			if ( is_numeric( $stamp ) && (int) $stamp > 0 && ( $now - (int) $stamp ) < self::BOOTSTRAP_RETRY ) {
				return true;
			}
		}
		if ( function_exists( 'get_option' ) ) {
			$stamp = get_option( self::BOOTSTRAP_QUEUED_OPTION, 0 );
			if ( is_numeric( $stamp ) && (int) $stamp > 0 && ( $now - (int) $stamp ) < self::BOOTSTRAP_RETRY ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Record that a bootstrap single event has been queued.
	 *
	 * @return void
	 */
	private static function mark_bootstrap_queued() {
		$now = self::now();
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::BOOTSTRAP_LOCK, $now, self::BOOTSTRAP_RETRY );
		}
		self::write_non_autoload_option( self::BOOTSTRAP_QUEUED_OPTION, $now );
	}

	/**
	 * Whether durable exponential failure backoff (1h -> 6h -> 24h) is currently active.
	 *
	 * @return bool
	 */
	private static function backoff_active() {
		$now = self::now();
		if ( function_exists( 'get_option' ) ) {
			$state = get_option( self::BACKOFF_OPTION, null );
			if ( is_array( $state ) && isset( $state['retry_after'] ) && (int) $state['retry_after'] > $now ) {
				return true;
			}
		}
		if ( function_exists( 'get_transient' ) ) {
			$retry_after = get_transient( self::BACKOFF_TRANSIENT );
			if ( is_numeric( $retry_after ) && (int) $retry_after > $now ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Advance exponential failure backoff (1h -> 6h -> 24h) in both option and transient storage.
	 *
	 * @param int $code HTTP status code or 0 for transport/storage failure.
	 * @return int Next retry unix timestamp.
	 */
	private static function record_backoff( $code = 0 ) {
		$now      = self::now();
		$attempts = 0;
		if ( function_exists( 'get_option' ) ) {
			$prev = get_option( self::BACKOFF_OPTION, null );
			if ( is_array( $prev ) && isset( $prev['attempts'] ) ) {
				$attempts = max( 0, (int) $prev['attempts'] );
			}
		} elseif ( function_exists( 'get_transient' ) ) {
			$prev_count = get_transient( self::BACKOFF_TRANSIENT . '_n' );
			if ( is_numeric( $prev_count ) ) {
				$attempts = max( 0, (int) $prev_count );
			}
		}

		++$attempts;
		$steps       = self::BACKOFF_STEPS;
		$idx         = min( $attempts - 1, count( $steps ) - 1 );
		$ttl         = (int) $steps[ $idx ];
		$retry_after = $now + $ttl;

		$state = array(
			'attempts'    => $attempts,
			'retry_after' => $retry_after,
			'last_code'   => (int) $code,
			'failed_at'   => $now,
		);
		self::write_non_autoload_option( self::BACKOFF_OPTION, $state );

		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::BACKOFF_TRANSIENT, $retry_after, $ttl );
			set_transient( self::BACKOFF_TRANSIENT . '_n', $attempts, 86400 * 7 );
		}

		return $retry_after;
	}

	/**
	 * Clear failure backoff and bootstrap queue markers after a successful refresh.
	 *
	 * @return void
	 */
	private static function clear_backoff() {
		self::delete_stored_option( self::BACKOFF_OPTION );
		self::delete_stored_option( self::BOOTSTRAP_QUEUED_OPTION );
		self::delete_stored_transient( self::BACKOFF_TRANSIENT );
		self::delete_stored_transient( self::BACKOFF_TRANSIENT . '_n' );
		self::delete_stored_transient( self::BOOTSTRAP_LOCK );
	}

	/**
	 * Read the stored slim catalog ETag, or empty string.
	 *
	 * @return string
	 */
	private static function stored_etag() {
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		return self::clean_etag( get_option( self::ETAG_OPTION, '' ) );
	}

	/**
	 * Save the slim catalog ETag in a non-autoloaded option.
	 *
	 * @param string $etag Raw ETag header value.
	 * @return void
	 */
	private static function save_etag( $etag ) {
		$clean = self::clean_etag( $etag );
		if ( '' === $clean ) {
			self::clear_etag();
			return;
		}
		self::write_non_autoload_option( self::ETAG_OPTION, $clean );
	}

	/**
	 * Delete any stored slim catalog ETag.
	 *
	 * @return void
	 */
	private static function clear_etag() {
		self::delete_stored_option( self::ETAG_OPTION );
	}

	/**
	 * Sanitize an HTTP ETag token for safe header echo.
	 *
	 * @param mixed $etag Candidate ETag value.
	 * @return string
	 */
	private static function clean_etag( $etag ) {
		if ( ! is_string( $etag ) ) {
			return '';
		}
		$etag = trim( $etag );
		if ( '' === $etag || strlen( $etag ) > 128 ) {
			return '';
		}
		if ( 0 !== preg_match( '/[\r\n\x00-\x1f\x7f]/', $etag ) ) {
			return '';
		}
		return $etag;
	}
}
