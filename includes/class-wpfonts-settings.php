<?php
/**
 * Plugin settings. The API key lives in its own option and is not autoloaded.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and saves WPFonts options.
 */

require_once __DIR__ . '/settings/trait-wpfonts-settings-read.php';
require_once __DIR__ . '/settings/trait-wpfonts-settings-sanitize.php';

class WPFonts_Settings {

	use WPFonts_Settings_Read_Trait;
	use WPFonts_Settings_Sanitize_Trait;

	const OPTION = 'wpfonts_settings';

	const KEY_OPTION = 'wpfonts_api_key';

	/**
	 * True while an internal write is passing key_status through sanitize.
	 *
	 * A browser POST cannot set this flag.
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * How many confirmed cloud faces one site can save.
	 *
	 * @var int
	 */
	const MAX_FACES = 12;
}
