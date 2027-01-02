<?php
/**
 * Local font packages. The plugin stores a zip the site owner already
 * downloaded. It does not slice fonts. On install, the package id follows
 * the catalog family wenfeng-{short} when the zip says what that short is.
 * The visible name is 文风· plus the font's own name when metadata, the
 * catalog, or the leading CSS comment has one. The id is not that label.
 * A successful install or replace runs wpfonts_package_installed.
 * wpfonts_package_deleted runs while the package directory is still present.
 * If that directory is already empty, the same hook still carries uploads_rel
 * so a listener can clear the object-storage prefix, and the filesystem
 * delete is still asked to remove that prefix.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Install, list, and delete on-site font packages.
 */

require_once __DIR__ . '/packages/class-wpfonts-wfpack-errors.php';
require_once __DIR__ . '/packages/class-wpfonts-wfpack-keys.php';
require_once __DIR__ . '/packages/class-wpfonts-wfpack-tail.php';
require_once __DIR__ . '/packages/class-wpfonts-wfpack-checks.php';
require_once __DIR__ . '/packages/class-wpfonts-wfpack-verifier.php';
require_once __DIR__ . '/packages/class-wpfonts-wfpack-remote.php';
require_once __DIR__ . '/packages/class-wpfonts-wfpack-health.php';
require_once __DIR__ . '/packages/class-wpfonts-zip-guard.php';
require_once __DIR__ . '/packages/trait-wpfonts-packages-wfpack.php';
require_once __DIR__ . '/packages/trait-wpfonts-packages-naming.php';
require_once __DIR__ . '/packages/trait-wpfonts-packages-css.php';
require_once __DIR__ . '/packages/trait-wpfonts-packages-install.php';
require_once __DIR__ . '/packages/trait-wpfonts-packages-fs.php';

class WPFonts_Packages {

	use WPFonts_Packages_Wfpack_Trait;
	use WPFonts_Packages_Naming_Trait;
	use WPFonts_Packages_CSS_Trait;
	use WPFonts_Packages_Install_Trait;
	use WPFonts_Packages_FS_Trait;

	const OPTION = 'wpfonts_packages';

	const MAX_BYTES = 83886080;

	const MAX_FILES = 4000;

	const MAX_DEPTH = 8;

	/**
	 * Prefix for a package title shown in the Font Library and the admin list.
	 *
	 * @var string
	 */
	const DISPLAY_PREFIX = '文风·';

	/**
	 * True while a healed package list is being saved.
	 *
	 * @var bool
	 */
	private static $persisting = false;
}
