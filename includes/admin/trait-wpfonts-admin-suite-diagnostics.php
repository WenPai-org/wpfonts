<?php
/**
 * WPFonts L0 suite diagnostics (`wenpai_site_diagnostics`, D-54) and white-label helpers.
 *
 * Strictly secret-free: never reads API keys, HMAC subset secrets, raw paths, or private domains.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Suite_Diagnostics_Trait {

	/**
	 * Report secret-free WPFonts diagnostics to WPCY Diagnose Hub (`wenpai_site_diagnostics`, D-54).
	 *
	 * @param mixed $entries Existing diagnostic entries.
	 * @return array<int|string, mixed>
	 */
	public static function filter_site_diagnostics( $entries ) {
		if ( ! is_array( $entries ) ) {
			$entries = array();
		}
		$ms_meta = isset( $entries['wpfonts']['multisite'] ) && is_array( $entries['wpfonts']['multisite'] ) ? $entries['wpfonts']['multisite'] : null;

		$settings   = WPFonts_Settings::get();
		$display    = self::suite_display();
		$wl         = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		$label      = self::display_title( $display );
		$plugin_lbl = '' !== $display['plugin_name']
			? $display['plugin_name']
			: ( ( $wl || '' !== $display['brand'] ) ? $label : 'WPFonts' );

		$cdn_on      = ! empty( $settings['cdn_enabled'] );
		$region      = WPFonts_Link::region( isset( $settings['region'] ) ? $settings['region'] : 'cn' );
		$custom      = WPFonts_Link::clean_custom_host( isset( $settings['custom_cdn_host'] ) ? $settings['custom_cdn_host'] : '' );
		$node_names  = self::region_labels();
		$region_text = '' !== $custom
			? __( '自定义域名', 'wpfonts' )
			: ( isset( $node_names[ $region ] ) ? $node_names[ $region ] . '（' . $region . '）' : $region );

		$counts      = self::active_font_counts( $settings );
		$cloud_count = $counts['cloud'];
		$pkg_count   = $counts['packages'];
		$font_count  = $counts['total'];

		$css_status = isset( $settings['css_status'] ) ? (string) $settings['css_status'] : '';
		$key_status = isset( $settings['key_status'] ) ? (string) $settings['key_status'] : '';
		$prec_on    = ! empty( $settings['precision_subset'] );
		$breaker_on = $prec_on && class_exists( 'WPFonts_Precision_Subset', false ) && WPFonts_Precision_Subset::is_breaker_open();
		$subset_id  = WPFonts_Link::subset( isset( $settings['subset'] ) ? $settings['subset'] : 'zh-common' );

		if ( $cdn_on ) {
			$has_warn = ( 0 === $cloud_count || 'missing' === $css_status || 'invalid' === $key_status || 'unreachable' === $key_status || $breaker_on );
			$status   = $has_warn ? 'warn' : 'ok';
			if ( 0 === $cloud_count ) {
				$summary = sprintf(
					/* translators: %s: region label. */
					__( '云端字体已开启（%s），尚未选择云端字体', 'wpfonts' ),
					$region_text
				);
			} elseif ( $has_warn ) {
				$summary = sprintf(
					/* translators: 1: region label, 2: active font count. */
					__( '云端字体已开启（%1$s），已启用 %2$d 款字体，需检查样式或接口状态', 'wpfonts' ),
					$region_text,
					$font_count
				);
			} else {
				$summary = sprintf(
					/* translators: 1: region label, 2: active font count. */
					__( '云端字体已开启（%1$s），已启用 %2$d 款字体', 'wpfonts' ),
					$region_text,
					$font_count
				);
			}
			$source_label = sprintf(
				/* translators: %s: region label. */
				__( '云端 CDN（%s）', 'wpfonts' ),
				$region_text
			);
		} elseif ( $pkg_count > 0 ) {
			$status       = 'ok';
			$source_label = __( '本地字体包', 'wpfonts' );
			$summary      = sprintf(
				/* translators: %d: active local font package count. */
				__( '本地字体包运行中，已启用 %d 款字体', 'wpfonts' ),
				$pkg_count
			);
		} else {
			$status       = 'info';
			$source_label = __( '系统字体', 'wpfonts' );
			$summary      = __( '系统字体运行中，未开启云端字体', 'wpfonts' );
		}

		$active_label = $font_count > 0
			? sprintf(
				/* translators: 1: total active fonts, 2: cloud font count, 3: package count. */
				__( '%1$d 款（云端 %2$d，本地包 %3$d）', 'wpfonts' ),
				$font_count,
				$cloud_count,
				$pkg_count
			)
			: __( '0 款（系统字体）', 'wpfonts' );

		if ( $prec_on ) {
			$subset_label = $breaker_on
				? __( '精细子集已开启（熔断回退至静态样式）', 'wpfonts' )
				: __( '精细子集与 1-RTT 预加载已开启', 'wpfonts' );
		} else {
			$subset_label = sprintf(
				/* translators: %s: subset code. */
				__( '静态子集（%s）', 'wpfonts' ),
				$subset_id
			);
			if ( ! empty( $settings['conditional_load'] ) ) {
				$subset_label .= __( '，按需加载已开启', 'wpfonts' );
			}
		}

		$wpsss_hooked = function_exists( 'has_action' ) && false !== has_action( 'wpfonts_package_installed' );
		$wpsss_ready  = function_exists( 'wpsss_is_available' ) && wpsss_is_available();
		$wpsss_loaded = $wpsss_hooked || class_exists( 'Wpsss_Wpfonts', false ) || defined( 'WPSSS_VERSION' );
		if ( $wpsss_ready || $wpsss_hooked ) {
			$wpsss_label = $wl ? __( '已联动对象存储同步', 'wpfonts' ) : __( '已联动文派智储', 'wpfonts' );
		} elseif ( $wpsss_loaded ) {
			$wpsss_label = $wl ? __( '已检测到对象存储插件（待配置）', 'wpfonts' ) : __( '已安装文派智储（待配置存储桶）', 'wpfonts' );
		} else {
			$wpsss_label = __( '未接入（仅本地存储）', 'wpfonts' );
		}

		$runtime = sprintf( 'WP %s / PHP %s', self::wp_version_label(), PHP_VERSION );
		$gf_off  = class_exists( 'WPFonts_Google_Fonts', false )
			? WPFonts_Google_Fonts::is_offline()
			: ( defined( 'WENPAI_OFFLINE_MODE' ) && WENPAI_OFFLINE_MODE );
		$gf_on   = class_exists( 'WPFonts_Google_Fonts', false )
			? WPFonts_Google_Fonts::is_enabled( $settings )
			: ( ! $gf_off && ( ! array_key_exists( 'google_fonts_accel', $settings ) || ! empty( $settings['google_fonts_accel'] ) ) );
		$gf_key     = isset( $settings['google_fonts_mirror'] ) ? (string) $settings['google_fonts_mirror'] : 'admincdn';
		$gf_choices = class_exists( 'WPFonts_Google_Fonts', false ) ? WPFonts_Google_Fonts::mirror_choices() : array();
		$gf_mirror  = isset( $gf_choices[ $gf_key ] ) ? $gf_choices[ $gf_key ] : __( 'adminCDN 国内加速', 'wpfonts' );
		$gf_sc      = class_exists( 'WPFonts_Google_Fonts', false )
			? WPFonts_Google_Fonts::scope_label( isset( $settings['google_fonts_scope'] ) ? $settings['google_fonts_scope'] : 'both' )
			: __( '前后台均加速', 'wpfonts' );
		if ( $gf_off ) {
			$gf_label = __( '离线模式已暂停', 'wpfonts' );
		} elseif ( $gf_on ) {
			$gf_label = sprintf(
				/* translators: 1: mirror label, 2: scope label. */
				__( '已开启（%1$s · %2$s）', 'wpfonts' ),
				$gf_mirror,
				$gf_sc
			);
		} else {
			$gf_label = __( '未开启', 'wpfonts' );
		}

		$entries['wpfonts'] = array(
			'slug'        => 'wpfonts',
			'name'        => $label,
			'label'       => $label,
			'plugin_name' => $plugin_lbl,
			'version'     => defined( 'WPFONTS_VERSION' ) ? (string) WPFONTS_VERSION : '',
			'status'      => $status,
			'summary'     => $summary,
			'items'       => array(
				array(
					'key'   => 'font_source',
					'label' => __( '字体来源', 'wpfonts' ),
					'value' => $source_label,
				),
				array(
					'key'   => 'active_fonts',
					'label' => __( '已启用字体', 'wpfonts' ),
					'value' => $active_label,
				),
				array(
					'key'   => 'google_fonts_accel',
					'label' => __( 'Google Fonts 加速', 'wpfonts' ),
					'value' => $gf_label,
				),
				array(
					'key'   => 'subset_preload',
					'label' => __( '子集与预加载', 'wpfonts' ),
					'value' => $subset_label,
				),
				array(
					'key'   => 'wpsss_offload',
					'label' => __( '对象存储联动', 'wpfonts' ),
					'value' => $wpsss_label,
				),
				array(
					'key'   => 'runtime',
					'label' => 'WordPress / PHP',
					'value' => $runtime,
				),
			),
		);

		if ( null !== $ms_meta ) {
			$entries['wpfonts']['multisite'] = $ms_meta;
		}

		return $entries;
	}

	/**
	 * Shared CDN region display labels.
	 *
	 * @return array<string, string>
	 */
	private static function region_labels() {
		return array(
			'cn' => __( '中国大陆', 'wpfonts' ),
			'hk' => __( '中国香港', 'wpfonts' ),
			'en' => __( '国际', 'wpfonts' ),
			'jp' => __( '日本', 'wpfonts' ),
		);
	}

	/**
	 * Count active cloud fonts and enabled local font packages.
	 *
	 * @param array $settings Public settings row.
	 * @return array{cloud:int,packages:int,total:int}
	 */
	private static function active_font_counts( array $settings ) {
		$cloud_count = count( WPFonts_Link::front_stylesheets( $settings ) );
		$pkg_count   = 0;
		foreach ( WPFonts_Packages::all() as $pkg ) {
			if ( ! empty( $pkg['enabled'] ) ) {
				++$pkg_count;
			}
		}
		return array(
			'cloud'    => $cloud_count,
			'packages' => $pkg_count,
			'total'    => $cloud_count + $pkg_count,
		);
	}

	/**
	 * Read WordPress core version without touching external URLs or paths.
	 *
	 * @return string
	 */
	private static function wp_version_label() {
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) && '' !== $GLOBALS['wp_version'] ) {
			return $GLOBALS['wp_version'];
		}
		if ( function_exists( 'get_bloginfo' ) ) {
			$ver = (string) get_bloginfo( 'version' );
			if ( '' !== $ver && 0 !== strpos( $ver, 'http' ) ) {
				return $ver;
			}
		}
		return __( '未知', 'wpfonts' );
	}

	/**
	 * Resolve plugin title honoring optional white-label brand without duplicating suffix.
	 *
	 * @param array $display Suite display map from self::suite_display().
	 * @return string
	 */
	private static function display_title( array $display ) {
		$brand  = isset( $display['brand'] ) ? (string) $display['brand'] : '';
		$suffix = __( '字库', 'wpfonts' );
		if ( '' === $brand ) {
			return __( '文派字库', 'wpfonts' );
		}
		if ( strlen( $brand ) >= strlen( $suffix ) && substr( $brand, -strlen( $suffix ) ) === $suffix ) {
			return $brand;
		}
		return $brand . $suffix;
	}

	/**
	 * Apply white-label brand and link overrides onto shell arguments.
	 *
	 * @param array $args Default shell arguments.
	 * @return array
	 */
	private static function apply_suite_display( array $args ) {
		$display = self::suite_display();
		$wl      = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		if ( '' !== $display['brand'] ) {
			$title           = self::display_title( $display );
			$args['name']    = $title;
			$args['version'] = $title . ' · ' . WPFONTS_VERSION;
		} elseif ( $wl ) {
			$args['version'] = __( '字库', 'wpfonts' ) . ' · ' . WPFONTS_VERSION;
		}
		if ( '' !== $display['feedback_url'] ) {
			$args['feedback_url'] = $display['feedback_url'];
		} elseif ( $wl ) {
			$args['feedback_url'] = '';
		}
		if ( '' !== $display['docs_url'] ) {
			$args['doc_url'] = $display['docs_url'];
		} elseif ( $wl ) {
			$args['doc_url'] = '';
		}
		return $args;
	}

	/**
	 * Render lightweight S2 unlock gate for WP-China-Yes region/whitelabel linkage on overview.
	 *
	 * @return void
	 */
	private static function render_wpcy_overview_gate() {
		if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
			return;
		}
		$display  = method_exists( __CLASS__, 'suite_display' ) ? self::suite_display() : array();
		$wl       = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		$wpcy_url = class_exists( 'Wenpai_Admin_Menu', false )
			? Wenpai_Admin_Menu::url( 'wpcy' )
			: add_query_arg( array( 'page' => 'wpcy' ), admin_url() );
		$gate     = array(
			'requires_plugin'     => 'wp-china-yes',
			'whitelabel'          => $wl,
			'feature_title'       => __( '区域节点跟随与白标协同', 'wpfonts' ),
			'feature_desc'        => __( '启用文派叶子后自动匹配区域线路并继承白标。', 'wpfonts' ),
			'active_desc'         => __( '已跟随文派叶子区域线路并继承白标。', 'wpfonts' ),
			'active_status_label' => __( '已联动', 'wpfonts' ),
			'manage_label'        => __( '打开设置', 'wpfonts' ),
			'manage_url'          => $wpcy_url,
		);
		if ( method_exists( 'Wenpai_Admin_UI', 'ecosystem_card' ) ) {
			Wenpai_Admin_UI::ecosystem_card(
				array( $gate ),
				array(
					'caller_slug' => 'wpfonts',
					'whitelabel'  => $wl,
				)
			);
			return;
		}
		if ( method_exists( 'Wenpai_Admin_UI', 'unlock_gate' ) ) {
			Wenpai_Admin_UI::unlock_gate( $gate );
		}
	}
}
