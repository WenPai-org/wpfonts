<?php
/**
 * Standard Demo-Data Fixture Pack engine for WPFonts (DEMO-STD-2026-21).
 *
 * Implements `seed`, `reset`, and `status` across `empty|demo|error|multisite`
 * with strict production refusal, idempotent `_wpfonts_demo_backup` snapshot,
 * and zero-residue rollback.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Demo_Fixtures', false ) ) {

	/**
	 * Offline synthetic demo seeder and snapshot restorer.
	 */
	final class WPFonts_Demo_Fixtures {

		const BACKUP_OPTION    = '_wpfonts_demo_backup';
		const STATE_OPTION     = '_wpfonts_demo_state';
		const SEEDED_AT_OPTION = '_wpfonts_demo_seeded_at';

		/** @var bool */
		private static $restoring = false;

		/**
		 * Whether a demo snapshot restore is currently running.
		 *
		 * @return bool
		 */
		public static function is_restoring() {
			return self::$restoring;
		}

		/**
		 * Site options snapshotted before seeding.
		 *
		 * @return string[]
		 */
		private static function site_option_keys() {
			return array(
				'wpfonts_settings',
				'wpfonts_api_key',
				'wpfonts_subset_secret',
				'wpfonts_packages',
				'wpfonts_usage',
				'wpfonts_catalog_snapshot',
				'wpfonts_ms_store',
			);
		}

		/**
		 * Network options snapshotted before seeding.
		 *
		 * @return string[]
		 */
		private static function network_option_keys() {
			return array(
				'wpfonts_ms_store',
				'wpfonts_network_enabled',
				'wpfonts_api_key',
				'wpfonts_subset_secret',
				'wenpai_core_hide_subsite_menu_wpfonts',
			);
		}

		/**
		 * Detect current WordPress environment type.
		 *
		 * @return string
		 */
		public static function environment_type() {
			if ( defined( 'WPFONTS_DEMO_ENV_OVERRIDE' ) && is_string( WPFONTS_DEMO_ENV_OVERRIDE ) ) {
				return WPFONTS_DEMO_ENV_OVERRIDE;
			}
			if ( function_exists( 'wp_get_environment_type' ) ) {
				return (string) wp_get_environment_type();
			}
			return 'production';
		}

		/**
		 * Seed synthetic demo fixtures for a target state.
		 *
		 * @param string $state      empty|demo|error|multisite.
		 * @param bool   $allow_prod Allow execution when environment is production.
		 * @return array<string, mixed>
		 */
		public static function seed( $state = 'demo', $allow_prod = false ) {
			$state = strtolower( trim( (string) $state ) );
			if ( ! in_array( $state, WPFonts_Demo_Catalog::states(), true ) ) {
				return array(
					'ok'      => false,
					'code'    => 'invalid_state',
					'message' => sprintf( '不支持的演示状态：%s（可选：empty, demo, error, multisite）。', $state ),
				);
			}

			$env = self::environment_type();
			if ( 'production' === $env && ! $allow_prod ) {
				return array(
					'ok'          => false,
					'code'        => 'production_refused',
					'environment' => $env,
					'message'     => '当前环境为 production，默认拒绝写入演示数据；如确需执行请显式传入 --allow-prod。',
				);
			}

			self::ensure_backup_snapshot();
			$preset = WPFonts_Demo_Catalog::preset( $state );

			self::$restoring = true;
			try {
				if ( is_array( $preset['network'] ) && class_exists( 'WPFonts_Multisite_Store', false ) ) {
					WPFonts_Multisite_Store::save_network_values( $preset['network']['values'], ! empty( $preset['network']['enabled'] ) );
					WPFonts_Multisite_Store::set_locked_keys( $preset['network']['locked'] );
					WPFonts_Multisite_Store::set_subsite_menu_hidden( ! empty( $preset['network']['hide_menu'] ) );
				}

				update_option( 'wpfonts_settings', $preset['settings'], false );
				if ( '' !== $preset['api_key'] ) {
					update_option( 'wpfonts_api_key', $preset['api_key'], false );
				} else {
					delete_option( 'wpfonts_api_key' );
				}
				if ( '' !== $preset['subset_secret'] ) {
					update_option( 'wpfonts_subset_secret', $preset['subset_secret'], false );
				} else {
					delete_option( 'wpfonts_subset_secret' );
				}
				update_option( 'wpfonts_packages', $preset['packages'], false );
				update_option( 'wpfonts_usage', $preset['usage'], false );
				update_option(
					'wpfonts_catalog_snapshot',
					array(
						'updated_at' => time(),
						'fonts'      => WPFonts_Demo_Catalog::catalog_rows(),
					),
					false
				);

				if ( function_exists( 'set_transient' ) && function_exists( 'delete_transient' ) ) {
					if ( is_array( $preset['breaker'] ) ) {
						set_transient( 'wpfonts_subset_breaker', $preset['breaker'], 900 );
					} else {
						delete_transient( 'wpfonts_subset_breaker' );
					}
				}

				$now = time();
				update_option( self::STATE_OPTION, $state, false );
				update_option( self::SEEDED_AT_OPTION, $now, false );
			} finally {
				self::$restoring = false;
			}

			return array(
				'ok'          => true,
				'state'       => $state,
				'environment' => $env,
				'seeded_at'   => $now,
				'message'     => sprintf( '文派字库演示数据已注入（state=%s）。', $state ),
			);
		}

		/**
		 * Capture idempotent pre-seed backup snapshot once.
		 *
		 * @return void
		 */
		private static function ensure_backup_snapshot() {
			$existing = get_option( self::BACKUP_OPTION, null );
			if ( is_array( $existing ) && isset( $existing['captured_at'] ) ) {
				return;
			}
			$sentinel = '__wpfonts_demo_absent__';
			$site     = array();
			foreach ( self::site_option_keys() as $k ) {
				$val        = get_option( $k, $sentinel );
				$site[ $k ] = ( $sentinel === $val ) ? array( 'exists' => false, 'value' => null ) : array( 'exists' => true, 'value' => $val );
			}
			$network = array();
			if ( function_exists( 'get_site_option' ) ) {
				foreach ( self::network_option_keys() as $nk ) {
					$nval           = get_site_option( $nk, $sentinel );
					$network[ $nk ] = ( $sentinel === $nval ) ? array( 'exists' => false, 'value' => null ) : array( 'exists' => true, 'value' => $nval );
				}
			}
			$breaker = function_exists( 'get_transient' ) ? get_transient( 'wpfonts_subset_breaker' ) : false;
			update_option(
				self::BACKUP_OPTION,
				array(
					'captured_at' => time(),
					'site'        => $site,
					'network'     => $network,
					'breaker'     => false !== $breaker ? array( 'exists' => true, 'value' => $breaker ) : array( 'exists' => false, 'value' => null ),
				),
				false
			);
		}

		/**
		 * Restore pre-demo options and remove all `_wpfonts_demo_*` keys.
		 *
		 * @return array<string, mixed>
		 */
		public static function reset() {
			$backup = get_option( self::BACKUP_OPTION, null );
			if ( ! is_array( $backup ) ) {
				delete_option( self::STATE_OPTION );
				delete_option( self::SEEDED_AT_OPTION );
				delete_option( self::BACKUP_OPTION );
				return array(
					'ok'       => true,
					'restored' => false,
					'message'  => '未检测到演示快照，已清理残留标记。',
				);
			}

			self::$restoring = true;
			try {
				if ( isset( $backup['network'] ) && is_array( $backup['network'] ) && function_exists( 'update_site_option' ) && function_exists( 'delete_site_option' ) ) {
					foreach ( $backup['network'] as $nk => $entry ) {
						if ( ! empty( $entry['exists'] ) ) {
							update_site_option( (string) $nk, $entry['value'] );
						} else {
							delete_site_option( (string) $nk );
						}
					}
				}
				if ( isset( $backup['site'] ) && is_array( $backup['site'] ) ) {
					foreach ( $backup['site'] as $k => $entry ) {
						if ( ! empty( $entry['exists'] ) ) {
							update_option( (string) $k, $entry['value'], false );
						} else {
							delete_option( (string) $k );
						}
					}
				}
				if ( function_exists( 'set_transient' ) && function_exists( 'delete_transient' ) && isset( $backup['breaker'] ) ) {
					if ( ! empty( $backup['breaker']['exists'] ) ) {
						set_transient( 'wpfonts_subset_breaker', $backup['breaker']['value'], 900 );
					} else {
						delete_transient( 'wpfonts_subset_breaker' );
					}
				}
			} finally {
				self::$restoring = false;
			}

			delete_option( self::STATE_OPTION );
			delete_option( self::SEEDED_AT_OPTION );
			delete_option( self::BACKUP_OPTION );

			if ( class_exists( 'WPFonts_Multisite_Store', false ) ) {
				WPFonts_Multisite_Store::reset_for_tests();
			}

			return array(
				'ok'       => true,
				'restored' => true,
				'message'  => '文派字库已恢复至演示前配置，演示快照已完全清理。',
			);
		}

		/**
		 * Inspect current demo fixture status.
		 *
		 * @return array<string, mixed>
		 */
		public static function status() {
			$backup = get_option( self::BACKUP_OPTION, null );
			$state  = (string) get_option( self::STATE_OPTION, '' );
			$seeded = (int) get_option( self::SEEDED_AT_OPTION, 0 );
			return array(
				'active'      => is_array( $backup ) && '' !== $state,
				'state'       => '' !== $state ? $state : 'none',
				'seeded_at'   => $seeded,
				'has_backup'  => is_array( $backup ),
				'environment' => self::environment_type(),
			);
		}
	}
}
