<?php
/**
 * Synthetic Chinese-station demo presets for WPFonts (DEMO-STD-2026-21).
 *
 * Strictly zero PII, zero real credentials, and zero external HTTP requests.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPFONTS_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Demo_Catalog', false ) ) {

	/**
	 * Synthetic state presets for `wp wpfonts demo`.
	 */
	final class WPFonts_Demo_Catalog {

		/**
		 * Supported demo state identifiers.
		 *
		 * @return string[]
		 */
		public static function states() {
			return array( 'empty', 'demo', 'error', 'multisite' );
		}

		/**
		 * Synthetic catalog rows for offline preview & Tushuo capture.
		 *
		 * @return array<int, array<string, mixed>>
		 */
		public static function catalog_rows() {
			return array(
				array(
					'id'       => 'ibmps',
					'slug'     => 'wenfeng-ibmps',
					'name'     => 'IBM Plex Sans SC',
					'family'   => 'IBM Plex Sans SC',
					'category' => 'sans-serif',
					'license'  => 'OFL-1.1',
				),
				array(
					'id'       => 'syhtcn',
					'slug'     => 'wenfeng-syhtcn',
					'name'     => '思源黑体 CN',
					'family'   => 'Source Han Sans SC',
					'category' => 'sans-serif',
					'license'  => 'OFL-1.1',
				),
				array(
					'id'       => '975yt',
					'slug'     => 'wenfeng-975yt',
					'name'     => '975 圆体',
					'family'   => '975Maru SC',
					'category' => 'sans-serif',
					'license'  => 'OFL-1.1',
				),
			);
		}

		/**
		 * Build synthetic preset payload for a state.
		 *
		 * @param string $state State identifier.
		 * @return array<string, mixed>
		 */
		public static function preset( $state ) {
			$base = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::defaults() : array();
			$now  = time();

			if ( 'empty' === $state ) {
				return array(
					'settings'      => $base,
					'api_key'       => '',
					'subset_secret' => '',
					'packages'      => array(),
					'usage'         => array(),
					'breaker'       => false,
					'network'       => null,
				);
			}

			if ( 'error' === $state ) {
				return array(
					'settings'      => array_merge(
						$base,
						array(
							'cdn_enabled'      => 1,
							'region'           => 'cn',
							'subset'           => 'zh-common',
							'family'           => 'wenfeng-missing-demo',
							'key_status'       => 'invalid',
							'key_checked'      => $now - 300,
							'css_status'       => 'missing',
							'css_face'         => '',
							'precision_subset' => 1,
						)
					),
					'api_key'       => 'wf_demo_invalid_placeholder_0000',
					'subset_secret' => '',
					'packages'      => array(),
					'usage'         => array( 'month' => gmdate( 'Y-m' ), 'requests' => 4120 ),
					'breaker'       => array( 'tripped_at' => $now - 120, 'failures' => 3, 'reason' => 'timeout_demo' ),
					'network'       => null,
				);
			}

			$healthy_settings = array_merge(
				$base,
				array(
					'cdn_enabled'      => 1,
					'region'           => 'cn',
					'subset'           => 'zh-common',
					'family'           => 'wenfeng-ibmps',
					'key_status'       => 'valid',
					'key_checked'      => $now - 600,
					'css_status'       => 'ok',
					'css_face'         => 'wenfeng-ibmps',
					'conditional_load' => 1,
					'precision_subset' => 1,
					'cjk_body'         => 'wenfeng-ibmps',
					'cjk_heading'      => 'wenfeng-syhtcn',
					'faces'            => array(
						'wenfeng-ibmps'  => array( 'status' => 'ok', 'face' => 'wenfeng-ibmps' ),
						'wenfeng-syhtcn' => array( 'status' => 'ok', 'face' => 'wenfeng-syhtcn' ),
					),
				)
			);

			$packages = array(
				'ibmps' => array(
					'id'           => 'ibmps',
					'name'         => 'IBM Plex Sans SC（本地分片包）',
					'family'       => 'IBM Plex Sans SC',
					'css'          => 'ibmps/result.css',
					'enabled'      => 1,
					'installed_at' => $now - 86400,
				),
			);

			if ( 'multisite' === $state ) {
				$site_override           = $healthy_settings;
				$site_override['subset'] = 'full';
				return array(
					'settings'      => $site_override,
					'api_key'       => 'wf_demo_valid_placeholder_1001',
					'subset_secret' => 'wf_demo_hmac_placeholder_2002',
					'packages'      => $packages,
					'usage'         => array( 'month' => gmdate( 'Y-m' ), 'requests' => 18420 ),
					'breaker'       => false,
					'network'       => array(
						'enabled'   => true,
						'values'    => array(
							'cdn_enabled'      => 1,
							'region'           => 'hk',
							'subset'           => 'zh-common',
							'family'           => 'wenfeng-ibmps',
							'conditional_load' => 1,
						),
						'locked'    => array( 'cdn_enabled', 'region' ),
						'hide_menu' => false,
					),
				);
			}

			return array(
				'settings'      => $healthy_settings,
				'api_key'       => 'wf_demo_valid_placeholder_1001',
				'subset_secret' => 'wf_demo_hmac_placeholder_2002',
				'packages'      => $packages,
				'usage'         => array( 'month' => gmdate( 'Y-m' ), 'requests' => 18420 ),
				'breaker'       => false,
				'network'       => null,
			);
		}
	}
}
