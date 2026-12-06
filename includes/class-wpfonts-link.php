<?php
/**
 * Allowlisted Windfonts stylesheet URLs.
 *
 * Public CSS is https://{cn|hk|en|jp|cdn|pro}.windfonts.com/api/css (or an
 * allowlisted enterprise custom CNAME). The live API
 * returns JSON, not CSS, unless family is set, so a font short name or a
 * project slug is required before the front prints a link. The API key is
 * never read here.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and checks stylesheet URLs.
 */

require_once __DIR__ . '/link/trait-wpfonts-link-hosts.php';
require_once __DIR__ . '/link/trait-wpfonts-link-specimens.php';
require_once __DIR__ . '/link/trait-wpfonts-link-allowlist.php';
require_once __DIR__ . '/link/trait-wpfonts-link-embed-probe.php';

class WPFonts_Link {

	use WPFonts_Link_Hosts_Trait;
	use WPFonts_Link_Specimens_Trait;
	use WPFonts_Link_Allowlist_Trait;
	use WPFonts_Link_Embed_Probe_Trait;

	/**
	 * Region id => hostname. Nothing else is allowed.
	 *
	 * @var array<string, string>
	 */
	const HOSTS = array(
		'cn'   => 'cn.windfonts.com',
		'hk'   => 'hk.windfonts.com',
		'en'   => 'en.windfonts.com',
		'jp'   => 'jp.windfonts.com',
		'auto' => 'cdn.windfonts.com',
		'pro'  => 'pro.windfonts.com',
	);

	/**
	 * Built-in region ids enabled by default for the browser speed probe in Stage 1.
	 *
	 * @var string[]
	 */
	const DEFAULT_ENABLED_PROBE_REGIONS = array( 'cn', 'hk', 'en', 'jp' );

	/**
	 * Subset ids the public CSS API accepts.
	 *
	 * @var string[]
	 */
	const SUBSETS = array( 'en', 'zh-common', 'zh', 'full' );

	/**
	 * Fixed health-check URL. CDN hosts do not serve this path.
	 *
	 * @var string
	 */
	const KEY_STATUS_URL = 'https://api.windfonts.com/v1/key/status';

	/**
	 * License comment required before every generated CDN link.
	 *
	 * Storefront constant WFProto.CDN_LICENSE_NOTE. Do not paraphrase.
	 *
	 * @var string
	 */
	const CDN_LICENSE_NOTE = '<!-- 此中文网页字体由文风字体（Windfonts）免费提供，您可以自由引用，请务必保留此授权许可标注 https://wenfeng.org/license -->';

	/**
	 * Canonical Windfonts license URL for minifier-safe attribution.
	 *
	 * @var string
	 */
	const CDN_LICENSE_URL = 'https://wenfeng.org/license';

	/**
	 * Minifier-safe HTML attribute attached to every Windfonts CDN link tag.
	 *
	 * @var string
	 */
	const CDN_LICENSE_ATTR = 'data-windfonts-license="https://wenfeng.org/license"';

	/**
	 * Minifier-safe CSS bang comment for inline Windfonts font-face blocks.
	 *
	 * Storefront constant WFProto.CDN_CSS_LICENSE_NOTE. Do not paraphrase.
	 *
	 * @var string
	 */
	const CDN_CSS_LICENSE_NOTE = '/*! 本页嵌入的字体由文风字体（Windfonts）提供，可自由使用；请保留本授权标注 https://wenfeng.org/license */';

	/**
	 * Console where fonts are uploaded. The plugin does not upload.
	 *
	 * @var string
	 */
	const CONSOLE_URL = 'https://app.windfonts.com';

	/**
	 * WenFeng marketing home. The settings footer does not link here.
	 *
	 * @var string
	 */
	const SITE_URL = 'https://wenfeng.org';

	/**
	 * Package short => CDN fonts-packages directory.
	 *
	 * CSS, Font Library family tokens, and package install ids stay
	 * wenfeng-*. Only the specimen URL path uses this alias.
	 *
	 * @var array<string, string>
	 */
	private const CDN_SPECIMEN_ALIASES = array(
		'xxzt'    => 'xzt',
		'syhtcjk' => 'syhtsc',
	);

	/**
	 * Vendored family short => OSS normalized map, from catalog-allowlist.json.
	 *
	 * @var array<string, string>|null
	 */
	private static $cdn_norm_map = null;

	/**
	 * family short => normalized directory, read once from the vendored
	 * storefront allowlist (data/catalog-allowlist.json, sourced from
	 * fonts-front fonts-list.json). Empty array when the file is unusable.
	 *
	 * @return array<string, string>
	 */
	private static function cdn_norm_map() {
		if ( null !== self::$cdn_norm_map ) {
			return self::$cdn_norm_map;
		}
		self::$cdn_norm_map = array();
		$path                = dirname( __DIR__ ) . '/data/catalog-allowlist.json';
		if ( is_readable( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Vendored plugin data file.
			$raw  = file_get_contents( $path );
			$json = is_string( $raw ) ? json_decode( $raw, true ) : null;
			if ( is_array( $json ) && isset( $json['fonts'] ) && is_array( $json['fonts'] ) ) {
				foreach ( $json['fonts'] as $row ) {
					if ( ! is_array( $row ) || ! isset( $row['fontFamily'], $row['normalized'] ) ) {
						continue;
					}
					$family = self::token( $row['fontFamily'], 80 );
					$norm   = self::token( $row['normalized'], 64 );
					if ( '' !== $family && '' !== $norm && 0 === strpos( $family, 'wenfeng-' ) ) {
						self::$cdn_norm_map[ substr( $family, 8 ) ] = $norm;
					}
				}
			}
		}
		return self::$cdn_norm_map;
	}
}
