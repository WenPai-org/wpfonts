<?php
/**
 * WordPress Site Health check for installed wfpack/v1.2 font packages.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Health', false ) ) {

	/**
	 * Registers `wpfonts_wfpack_integrity` under Site Health direct tests.
	 */
	final class WPFonts_Wfpack_Health {

		/**
		 * Attach Site Health filter.
		 *
		 * @return void
		 */
		public static function init() {
			if ( function_exists( 'add_filter' ) ) {
				add_filter( 'site_status_tests', array( __CLASS__, 'register_test' ) );
			}
		}

		/**
		 * Register the direct integrity test.
		 *
		 * @param array<string, mixed> $tests Existing Site Health tests.
		 * @return array<string, mixed>
		 */
		public static function register_test( $tests ) {
			if ( ! is_array( $tests ) ) {
				$tests = array();
			}
			$tests['direct']['wpfonts_wfpack_integrity'] = array(
				'label' => __( '文派字库本地字体包完整性', 'wpfonts' ),
				'test'  => array( __CLASS__, 'run_test' ),
			);
			return $tests;
		}

		/**
		 * Execute disk verification across all installed packages.
		 *
		 * @return array<string, mixed>
		 */
		public static function run_test() {
			$results = class_exists( 'WPFonts_Packages', false ) ? WPFonts_Packages::verify_all_installed() : array();
			$broken  = array();
			$degraded = 0;
			foreach ( $results as $id => $row ) {
				if ( empty( $row['ok'] ) ) {
					$broken[] = $id;
				} elseif ( isset( $row['sig_status'] ) && 'sodium_missing' === $row['sig_status'] ) {
					++$degraded;
				}
			}

			if ( array() !== $broken ) {
				return array(
					'label'       => __( '部分本地字体包校验未通过', 'wpfonts' ),
					'status'      => 'critical',
					'badge'       => array( 'label' => __( '文派字库', 'wpfonts' ), 'color' => 'red' ),
					'description' => '<p>' . esc_html( sprintf( __( '以下字体包存在分片缺失或文件异常：%s。请重新安装官方 .wfpack 包。', 'wpfonts' ), implode( '、', $broken ) ) ) . '</p>',
					'actions'     => '',
					'test'        => 'wpfonts_wfpack_integrity',
				);
			}

			if ( $degraded > 0 ) {
				return array(
					'label'       => __( '本地字体包分片完整（未启用 libsodium）', 'wpfonts' ),
					'status'      => 'recommended',
					'badge'       => array( 'label' => __( '文派字库', 'wpfonts' ), 'color' => 'orange' ),
					'description' => '<p>' . esc_html__( '全部本地字体包分片哈希核对正常，但当前 PHP 未启用 libsodium，跳过了官方签名校验。', 'wpfonts' ) . '</p>',
					'actions'     => '',
					'test'        => 'wpfonts_wfpack_integrity',
				);
			}

			return array(
				'label'       => sprintf( __( '本地字体包完整性正常（已检查 %d 个）', 'wpfonts' ), count( $results ) ),
				'status'      => 'good',
				'badge'       => array( 'label' => __( '文派字库', 'wpfonts' ), 'color' => 'blue' ),
				'description' => '<p>' . esc_html__( '已安装的本地字体包通过完整性检查。', 'wpfonts' ) . '</p>',
				'actions'     => '',
				'test'        => 'wpfonts_wfpack_integrity',
			);
		}
	}
}
