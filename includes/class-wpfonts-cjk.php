<?php
/**
 * Site-level Chinese fallback. Plugin CSS and a stylesheet filter.
 *
 * Enabled packages and confirmed 文风云 faces can be assigned to body text,
 * headings, and a site fallback. The fallback is inserted into Latin stacks
 * before the first generic family, including `.has-*-font-family` rules that
 * use `!important`. Theme JSON and the user Global Styles post are not edited
 * here. WPFonts_Global_Styles still copies owned families on its own.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the Chinese assignment and prints it.
 */

require_once __DIR__ . '/cjk/trait-wpfonts-cjk-choices.php';
require_once __DIR__ . '/cjk/trait-wpfonts-cjk-fallbacks.php';
require_once __DIR__ . '/cjk/trait-wpfonts-cjk-css.php';
require_once __DIR__ . '/cjk/trait-wpfonts-cjk-locale.php';

class WPFonts_CJK {

	use WPFonts_CJK_Choices_Trait;
	use WPFonts_CJK_Fallbacks_Trait;
	use WPFonts_CJK_CSS_Trait;
	use WPFonts_CJK_Locale_Trait;

	/**
	 * Settings keys on wpfonts_settings.
	 *
	 * Empty body and heading follow cjk_fallback. Values are `pkg:{id}` or
	 * `cloud:{wenfeng-token}`.
	 *
	 * @var string[]
	 */
	const KEYS = array( 'cjk_fallback', 'cjk_body', 'cjk_heading' );

	/**
	 * True after the inline stylesheet has been attached once this request.
	 *
	 * @var bool
	 */
	private static $enqueued = false;

	/**
	 * Front stylesheet and the global-styles rewrite.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_get_global_stylesheet', array( __CLASS__, 'filter_global_stylesheet' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_front' ), 20 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue_editor' ) );
	}
}

WPFonts_CJK::init();
