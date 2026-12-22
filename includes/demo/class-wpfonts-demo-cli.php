<?php
/**
 * WP-CLI command `wp wpfonts demo <seed|reset|status>` (DEMO-STD-2026-21).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Demo_CLI_Command', false ) ) {

	/**
	 * Manage synthetic demo fixtures for WPFonts (`empty|demo|error|multisite`).
	 */
	final class WPFonts_Demo_CLI_Command {

		/**
		 * Seed synthetic demo fixtures.
		 *
		 * ## OPTIONS
		 *
		 * [--state=<state>]
		 * : Target state (`empty`, `demo`, `error`, `multisite`). Default `demo`.
		 *
		 * [--allow-prod]
		 * : Explicitly permit seeding in a `production` environment.
		 *
		 * @param array<int, string>   $args       Positional args.
		 * @param array<string, mixed> $assoc_args Associative flags.
		 * @return void
		 */
		public function seed( $args, $assoc_args ) {
			unset( $args );
			$state      = isset( $assoc_args['state'] ) ? (string) $assoc_args['state'] : 'demo';
			$allow_prod = ! empty( $assoc_args['allow-prod'] );
			$res        = WPFonts_Demo_Fixtures::seed( $state, $allow_prod );
			if ( empty( $res['ok'] ) ) {
				WP_CLI::error( isset( $res['message'] ) ? (string) $res['message'] : '演示数据注入失败。' );
				return;
			}
			WP_CLI::success( (string) $res['message'] );
		}

		/**
		 * Reset synthetic demo fixtures and restore pre-demo snapshot.
		 *
		 * @param array<int, string>   $args       Positional args.
		 * @param array<string, mixed> $assoc_args Associative flags.
		 * @return void
		 */
		public function reset( $args, $assoc_args ) {
			unset( $args, $assoc_args );
			$res = WPFonts_Demo_Fixtures::reset();
			WP_CLI::success( (string) $res['message'] );
		}

		/**
		 * Print current demo fixture status.
		 *
		 * ## OPTIONS
		 *
		 * [--format=<format>]
		 * : Output format (`json` or `table`). Default `json`.
		 *
		 * @param array<int, string>   $args       Positional args.
		 * @param array<string, mixed> $assoc_args Associative flags.
		 * @return void
		 */
		public function status( $args, $assoc_args ) {
			unset( $args );
			$status = WPFonts_Demo_Fixtures::status();
			$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'json';
			if ( 'table' === $format && function_exists( '\WP_CLI\Utils\format_items' ) ) {
				\WP_CLI\Utils\format_items( 'table', array( $status ), array( 'active', 'state', 'seeded_at', 'has_backup', 'environment' ) );
				return;
			}
			WP_CLI::line( (string) wp_json_encode( $status ) );
		}
	}
}
