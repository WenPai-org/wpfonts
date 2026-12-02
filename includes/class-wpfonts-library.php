<?php
/**
 * Font Library collections for installed packages and the Windfonts catalog.
 *
 * Registering a collection does not write theme.json or Global Styles. WordPress
 * writes those only when someone installs a family from the Font Library.
 * Disabled and deleted packages are left out of the next registration.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and registers the two WPFonts collections.
 */

require_once __DIR__ . '/library/trait-wpfonts-library-collections.php';
require_once __DIR__ . '/library/trait-wpfonts-library-faces-specimens.php';

class WPFonts_Library {

	use WPFonts_Library_Collections_Trait;
	use WPFonts_Library_Faces_Specimens_Trait;

	const PACKAGES_SLUG = 'wpfonts-packages';

	const CLOUD_SLUG = 'wpfonts-cloud';

	/**
	 * Hook registration.
	 *
	 * Priority 20 is before the system collections at 25, so 文风字体 and 文风云
	 * are inserted ahead of 系统 · 中文.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_render_specimen' ), 0 );
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
	}
}

WPFonts_Library::init();
