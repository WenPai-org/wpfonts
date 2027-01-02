<?php
/**
 * WordPress 6.9+ Core Abilities API registration for WPFonts.
 *
 * Exposes read-only `wpfonts/status` under the `wenpai` ability category.
 * Strictly secret-free: never exposes `subset_secret`, API keys, or tokens.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'WPFonts_Abilities', false ) ) {
	return;
}

/**
 * Registers and executes read-only WPFonts Core Abilities.
 */
class WPFonts_Abilities {

	/**
	 * Shared WenPai ability category slug.
	 *
	 * @var string
	 */
	const CATEGORY = 'wenpai';

	/**
	 * Read-only plugin status ability identifier.
	 *
	 * @var string
	 */
	const ABILITY_STATUS = 'wpfonts/status';

	/**
	 * Attach WordPress 6.9+ Abilities API hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the shared `wenpai` ability category if not already registered.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( '文派生态', 'wpfonts' ),
				'description' => __( '文派开源插件提供的只读状态查询与站点治理能力。', 'wpfonts' ),
			)
		);
	}

	/**
	 * Register the read-only `wpfonts/status` Core Ability.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			self::ABILITY_STATUS,
			array(
				'label'               => __( '文派字库状态查询', 'wpfonts' ),
				'description'         => __( '只读返回文派字库版本、当前字族、云端字体开关、节点、按需加载、精准子集化启用标志与生态服务状态，不含任何密钥或敏感凭据。', 'wpfonts' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'version'                            => array( 'type' => 'string' ),
						'active_font_family'                 => array( 'type' => 'string' ),
						'active_font_families'               => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'cdn_enabled'                        => array( 'type' => 'boolean' ),
						'region'                             => array( 'type' => 'string' ),
						'subset'                             => array( 'type' => 'string' ),
						'conditional_load'                   => array( 'type' => 'boolean' ),
						'google_fonts_accel'                 => array( 'type' => 'boolean' ),
						'google_fonts_mirror'                => array( 'type' => 'string' ),
						'google_fonts_scope'                 => array( 'type' => 'string' ),
						'precision_subset_enabled'           => array( 'type' => 'boolean' ),
						'precision_subset_secret_configured' => array( 'type' => 'boolean' ),
						'precision_subset_breaker_open'      => array( 'type' => 'boolean' ),
						'system_collections'                 => array( 'type' => 'object' ),
						'eco_services'                       => array( 'type' => 'object' ),
						'packages_summary'                   => array( 'type' => 'object' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_status' ),
				'permission_callback' => array( __CLASS__, 'can_read_status' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Permission callback: only administrators (`manage_options`) may read status.
	 *
	 * @return bool
	 */
	public static function can_read_status() {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Execute callback for `wpfonts/status`.
	 *
	 * Returns strictly sanitized, secret-free plugin and ecosystem status.
	 * Never reads or returns `subset_secret` or API key values.
	 *
	 * @param mixed $input Unused ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_status( $input = array() ) {
		unset( $input );

		$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
		$families = self::collect_active_families( $settings );
		$raw_fam  = isset( $settings['family'] ) ? (string) $settings['family'] : '';
		$primary  = '' !== $raw_fam
			? $raw_fam
			: ( isset( $families[0] ) ? $families[0] : '' );

		$region = class_exists( 'WPFonts_Link', false )
			? WPFonts_Link::region( isset( $settings['region'] ) ? $settings['region'] : 'cn' )
			: ( isset( $settings['region'] ) ? (string) $settings['region'] : 'cn' );

		$subset = class_exists( 'WPFonts_Link', false )
			? WPFonts_Link::subset( isset( $settings['subset'] ) ? $settings['subset'] : 'zh-common' )
			: ( isset( $settings['subset'] ) ? (string) $settings['subset'] : 'zh-common' );

		$system_collections = array();
		foreach ( array( 'cn', 'en', 'jp', 'kr' ) as $code ) {
			$key                         = 'system_' . $code;
			$system_collections[ $code ] = array_key_exists( $key, $settings ) ? ! empty( $settings[ $key ] ) : true;
		}

		$eco_status = class_exists( 'WPFonts_Ecosystem', false )
			? WPFonts_Ecosystem::status()
			: array(
				'offline_mode'      => false,
				'declared_services' => array(),
				'services'          => array(),
			);

		$precision_enabled = ! empty( $settings['precision_subset'] );
		$has_subset_secret = class_exists( 'WPFonts_Settings', false ) && method_exists( 'WPFonts_Settings', 'has_subset_secret' )
			? (bool) WPFonts_Settings::has_subset_secret()
			: false;
		$breaker_open      = $precision_enabled
			&& class_exists( 'WPFonts_Precision_Subset', false )
			&& method_exists( 'WPFonts_Precision_Subset', 'is_breaker_open' )
			? (bool) WPFonts_Precision_Subset::is_breaker_open()
			: false;

		return array(
			'version'                            => defined( 'WPFONTS_VERSION' ) ? (string) WPFONTS_VERSION : '',
			'active_font_family'                 => $primary,
			'active_font_families'               => $families,
			'cdn_enabled'                        => ! empty( $settings['cdn_enabled'] ),
			'region'                             => $region,
			'subset'                             => $subset,
			'conditional_load'                   => ! empty( $settings['conditional_load'] ),
			'google_fonts_accel'                 => class_exists( 'WPFonts_Google_Fonts', false ) ? WPFonts_Google_Fonts::is_enabled( $settings ) : ! empty( $settings['google_fonts_accel'] ),
			'google_fonts_mirror'                => isset( $settings['google_fonts_mirror'] ) ? (string) $settings['google_fonts_mirror'] : 'admincdn',
			'google_fonts_scope'                 => isset( $settings['google_fonts_scope'] ) ? (string) $settings['google_fonts_scope'] : 'both',
			'precision_subset_enabled'           => $precision_enabled,
			'precision_subset_secret_configured' => $has_subset_secret,
			'precision_subset_breaker_open'      => $breaker_open,
			'system_collections'                 => $system_collections,
			'eco_services'                       => $eco_status,
			'packages_summary'                   => class_exists( 'WPFonts_Packages', false ) && method_exists( 'WPFonts_Packages', 'status_summary' )
				? WPFonts_Packages::status_summary()
				: array( 'total' => 0, 'wfpack_count' => 0, 'verified_count' => 0, 'brand_lines' => array(), 'windtype_ready' => array( 'dark_antihalation' => false, 'a11y_zero_reflow' => false ) ),
		);
	}

	/**
	 * Collect sanitized active cloud font family tokens.
	 *
	 * @param array<string, mixed> $settings Public settings row.
	 * @return string[]
	 */
	private static function collect_active_families( array $settings ) {
		$families = array();
		if ( ! empty( $settings['family'] ) && is_string( $settings['family'] ) ) {
			$families[] = $settings['family'];
		}
		if ( class_exists( 'WPFonts_Settings', false ) && method_exists( 'WPFonts_Settings', 'confirmed_faces' ) ) {
			foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
				if ( is_array( $face ) && ! empty( $face['family'] ) && is_string( $face['family'] ) ) {
					if ( ! in_array( $face['family'], $families, true ) ) {
						$families[] = $face['family'];
					}
				}
			}
		}
		return $families;
	}
}
