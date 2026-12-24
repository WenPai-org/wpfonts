<?php
/**
 * Wenpai_Admin_Settings schema for the wpfonts_settings option.
 *
 * Contract only: WPFonts_Settings::sanitize_form() stays the single sanitize
 * callback on the 'wpfonts' settings group, so the kit instance's own
 * register_setting() is removed right after register().
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/settings/trait-wpfonts-schema-strings.php';

/**
 * Registers the kit settings schema for wpfonts_settings.
 */
class WPFonts_Schema {

	use WPFonts_Schema_Strings_Trait;

	const OPTION = 'wpfonts_settings';
	const GROUP  = 'wpfonts';

	/**
	 * Shared kit instance, registered once.
	 *
	 * @return Wenpai_Admin_Settings|null
	 */
	public static function framework() {
		if ( ! class_exists( 'Wenpai_Admin_Settings', false ) ) {
			return null;
		}
		$fw = Wenpai_Admin_Settings::get_instance( self::OPTION );
		if ( null === $fw ) {
			$fw = Wenpai_Admin_Settings::register(
				self::OPTION,
				self::fields(),
				array(
					'group'   => self::GROUP,
					'strings' => self::strings(),
				)
			);
			if ( function_exists( 'remove_action' ) ) {
				remove_action( 'admin_init', array( $fw, 'register_setting' ) );
			}
		}
		return $fw;
	}

	/**
	 * admin_init entry point, called from WPFonts_Admin::register_settings().
	 *
	 * @return void
	 */
	public static function register() {
		self::framework();
	}

	/**
	 * Field schema for keys posted to or stored in wpfonts_settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields() {
		$cdn    = array( 'field' => 'cdn_enabled', 'value' => '1' );
		$subset = array( 'field' => 'precision_subset', 'value' => '1' );
		$gfonts = array( 'field' => 'google_fonts_accel', 'value' => '1' );

		$gf_mirrors = class_exists( 'WPFonts_Google_Fonts', false )
			? WPFonts_Google_Fonts::mirror_choices()
			: array(
				'admincdn'      => __( 'googlefonts.admincdn.com（推荐 · 文风加速节点）', 'wpfonts' ),
				'wenpai'        => 'googlefonts.wenpai.com.cn',
				'feibisi'       => 'googlefonts.feibisi.com.cn',
				'googleapis_cn' => 'fonts.googleapis.cn',
			);
		$gf_scopes  = class_exists( 'WPFonts_Google_Fonts', false )
			? WPFonts_Google_Fonts::scope_choices()
			: array(
				'both'     => __( '前后台均加速', 'wpfonts' ),
				'frontend' => __( '仅前台', 'wpfonts' ),
				'admin'    => __( '仅后台', 'wpfonts' ),
			);

		$cjk_choices = static function () {
			$out  = array();
			$rows = class_exists( 'WPFonts_CJK', false ) ? WPFonts_CJK::choices() : array();
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || ! isset( $row['value'] ) ) {
					continue;
				}
				$entry = array( 'label' => isset( $row['label'] ) ? (string) $row['label'] : (string) $row['value'] );
				if ( isset( $row['group'] ) && '' !== (string) $row['group'] ) {
					$entry['group'] = (string) $row['group'];
				}
				$out[ (string) $row['value'] ] = $entry;
			}
			return $out;
		};

		$cjk_groups = array(
			'package' => __( '文风字体包', 'wpfonts' ),
			'cloud'   => __( '文风云', 'wpfonts' ),
		);

		$system = array();
		foreach ( array(
			'cn' => __( '系统 · 中文', 'wpfonts' ),
			'en' => __( '系统 · 英文', 'wpfonts' ),
			'jp' => __( '系统 · 日文', 'wpfonts' ),
			'kr' => __( '系统 · 韩文', 'wpfonts' ),
		) as $code => $label ) {
			$system[ 'system_' . $code ] = array(
				'type'    => 'toggle',
				'default' => 1,
				'label'   => $label,
				'desc'    => __( '默认都开启。取消勾选后，这一组不再出现在字体库。', 'wpfonts' ),
			);
		}

		return array_merge(
			array(
				'google_fonts_accel'  => array(
					'type'    => 'toggle',
					'default' => 1,
					'label'   => __( 'Google Fonts 国内加速', 'wpfonts' ),
					'desc'    => __( '默认开启。自动替换主题与插件中的 Google Fonts 链接为国内镜像节点，无需修改主题代码。', 'wpfonts' ),
				),
				'google_fonts_mirror' => array(
					'type'       => 'select',
					'default'    => 'admincdn',
					'label'      => __( 'Google Fonts 加速节点', 'wpfonts' ),
					'desc'       => __( '自动同步替换 fonts.googleapis.com 与 fonts.gstatic.com。默认使用文风加速节点。', 'wpfonts' ),
					'choices'    => $gf_mirrors,
					'depends_on' => $gfonts,
				),
				'google_fonts_scope'  => array(
					'type'       => 'select',
					'default'    => 'both',
					'mode'       => 'advanced',
					'label'      => __( 'Google Fonts 生效范围', 'wpfonts' ),
					'desc'       => __( '可按需限定在前台、后台或前后台同时替换，默认前后台均加速。', 'wpfonts' ),
					'choices'    => $gf_scopes,
					'depends_on' => $gfonts,
				),
				'cdn_enabled'         => array(
					'type'    => 'toggle',
					'default' => 0,
					'label'   => __( '开启文风云', 'wpfonts' ),
					'desc'    => __( '默认关闭。开启并保存后，前台加载文风样式；关闭时只使用系统字体。', 'wpfonts' ),
				),
			),
			$system,
			array(
				'cjk_fallback' => array(
					'type'    => 'select',
					'default' => '',
					'label'   => __( '中文回退', 'wpfonts' ),
					'desc'    => __( '从已启用的文风字体包，或已确认的文风云里选。留空则这一项不单独指定。', 'wpfonts' ),
					'choices' => $cjk_choices,
					'groups'  => $cjk_groups,
				),
				'cjk_body'     => array(
					'type'    => 'select',
					'default' => '',
					'label'   => __( '正文', 'wpfonts' ),
					'choices' => $cjk_choices,
					'groups'  => $cjk_groups,
				),
				'cjk_heading'  => array(
					'type'    => 'select',
					'default' => '',
					'label'   => __( '标题', 'wpfonts' ),
					'choices' => $cjk_choices,
					'groups'  => $cjk_groups,
				),
			),
			array(
				'region'           => array(
					'type'       => 'choice',
					'default'    => 'cn',
					'mode'       => 'advanced',
					'label'      => __( '区域', 'wpfonts' ),
					'desc'       => __( '选择文风云字体的加速线路。智能全球双线（cdn.windfonts.com）与商业高速专线需对应公网 DNS 启用后生效。', 'wpfonts' ),
					'choices'    => array(
						'cn'   => array( 'label' => __( '中国大陆', 'wpfonts' ), 'desc' => 'cn.windfonts.com' ),
						'hk'   => array( 'label' => __( '中国香港', 'wpfonts' ), 'desc' => __( 'hk.windfonts.com · 免 Key 兼容', 'wpfonts' ) ),
						'en'   => array( 'label' => __( '国际', 'wpfonts' ), 'desc' => 'en.windfonts.com' ),
						'jp'   => array( 'label' => __( '日本', 'wpfonts' ), 'desc' => 'jp.windfonts.com' ),
						'auto' => array( 'label' => __( '智能全球双线', 'wpfonts' ), 'desc' => __( 'cdn.windfonts.com · 需 DNS 启用', 'wpfonts' ) ),
						'pro'  => array( 'label' => __( '商业高速专线', 'wpfonts' ), 'desc' => __( 'pro.windfonts.com · 商业高速专线', 'wpfonts' ) ),
					),
					'depends_on' => $cdn,
				),
				'follow_wpcy_region' => array(
					'type'                 => 'toggle',
					'default'              => 0,
					'mode'                 => 'advanced',
					'label'                => __( '跟随文派叶子区域加速策略', 'wpfonts' ),
					'desc'                 => __( '启用文派叶子后自动匹配大陆、香港或海外最优加速节点并继承白标；系统字体与手动区域始终免费。', 'wpfonts' ),
					'depends_on'           => $cdn,
					'requires_plugin'      => 'wp-china-yes',
					'requires_plugin_args' => array(
						'feature_desc' => __( '启用文派叶子后自动匹配大陆、香港或海外最优加速节点并继承白标。', 'wpfonts' ),
						'cta_label'    => __( '了解文派叶子', 'wpfonts' ),
						'manage_label' => __( '前往管理', 'wpfonts' ),
					),
				),
				'custom_cdn_host'  => array(
					'type'        => 'text',
					'default'     => '',
					'mode'        => 'advanced',
					'label'       => __( '企业自定义域名', 'wpfonts' ),
					'placeholder' => 'fonts.example.com',
					'desc'        => __( '选填。仅支持已在文风控制台绑定并解析的纯 HTTPS 域名（不含路径或端口），留空则使用上方区域线路。', 'wpfonts' ),
					'sanitize'    => array( 'WPFonts_Link', 'clean_custom_host' ),
					'depends_on'  => $cdn,
				),
				'families'         => array(
					'type'       => 'multicheck',
					'default'    => array(),
					'label'      => __( '选用字体', 'wpfonts' ),
					'choices'    => array(),
					'mode'       => 'advanced',
					'depends_on' => $cdn,
				),
				'family'           => array(
					'type'       => 'text',
					'default'    => '',
					'label'      => __( '字体名', 'wpfonts' ),
					'desc'       => __( '也可直接填写，例如 wenfeng-ibmps。填了项目名后，公开地址可以不填字体名。', 'wpfonts' ),
					'depends_on' => $cdn,
				),
				'subset'           => array(
					'type'       => 'choice',
					'default'    => 'zh-common',
					'mode'       => 'advanced',
					'label'      => __( '字符范围', 'wpfonts' ),
					'desc'       => __( '字符范围决定远程字体包的大小，范围越小包越小。', 'wpfonts' ),
					'choices'    => array(
						'en'        => array( 'label' => __( '西文', 'wpfonts' ), 'desc' => __( '体积最小，主要覆盖拉丁字符。', 'wpfonts' ) ),
						'zh-common' => array( 'label' => __( '常用中文（推荐）', 'wpfonts' ), 'desc' => __( '日常中文站点够用，体积适中。', 'wpfonts' ) ),
						'zh'        => array( 'label' => __( '较全中文', 'wpfonts' ), 'desc' => __( '生僻字更多，体积明显更大。', 'wpfonts' ) ),
						'full'      => array( 'label' => __( '全量', 'wpfonts' ), 'desc' => __( '最大包，仅在确实需要时使用。', 'wpfonts' ) ),
					),
					'depends_on' => $cdn,
				),
				'conditional_load' => array(
					'type'       => 'toggle',
					'default'    => 0,
					'mode'       => 'advanced',
					'label'      => __( '按页面按需加载', 'wpfonts' ),
					'desc'       => __( '仅在页面实际用到对应字族时输出样式表。', 'wpfonts' ),
					'depends_on' => $cdn,
				),
				'precision_subset' => array(
					'type'       => 'toggle',
					'default'    => 0,
					'mode'       => 'advanced',
					'label'      => __( '标题与导航精准子集', 'wpfonts' ),
					'desc'       => __( '仅对 300 字以内的标题、导航与艺术字启用按需裁剪，超限或连接受阻时自动回退标准静态分片，正文不受影响。', 'wpfonts' ),
					'depends_on' => $cdn,
				),
				'subset_secret'    => array(
					'type'       => 'secret',
					'default'    => '',
					'mode'       => 'advanced',
					'label'      => __( '子集签发密钥', 'wpfonts' ),
					'depends_on' => $subset,
				),
				'api_key'          => array(
					'type'    => 'secret',
					'default' => '',
					'label'   => __( '文风 API Key', 'wpfonts' ),
				),
				'project_slug'     => array(
					'type'       => 'text',
					'default'    => '',
					'label'      => __( '项目名', 'wpfonts' ),
					'desc'       => __( '选填。填写后前台改用项目样式。域名白名单在文风控制台配置，不在本插件里改。', 'wpfonts' ),
					'mode'       => 'advanced',
					'depends_on' => $cdn,
				),
			),
			array(
				'faces'       => array( 'type' => 'multicheck', 'default' => array(), 'label' => __( '已确认的文风云字体', 'wpfonts' ) ),
				'key_status'  => array( 'type' => 'text', 'default' => '', 'label' => __( 'API Key 验证状态', 'wpfonts' ) ),
				'key_checked' => array( 'type' => 'number', 'default' => 0, 'label' => __( 'API Key 验证时间', 'wpfonts' ) ),
				'css_status'  => array( 'type' => 'text', 'default' => '', 'label' => __( '样式表检查状态', 'wpfonts' ) ),
				'css_face'    => array( 'type' => 'text', 'default' => '', 'label' => __( '样式表字体名', 'wpfonts' ) ),
			)
		);
	}
}
