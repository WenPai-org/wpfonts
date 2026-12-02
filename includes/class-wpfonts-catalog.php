<?php
/**
 * Local Windfonts font catalog.
 *
 * The settings screen reads one JSON snapshot and does not call the directory
 * on a normal render. WP-Cron rewrites that file about once a month. The
 * settings button can refresh it sooner, with a short cooldown. A failed
 * refresh leaves a good snapshot in place. A new install with no snapshot
 * queues one immediate refresh and does not fetch during activation.
 *
 * Snapshot path: wp-content/uploads/wpfonts/catalog.json
 * Shape: { "updated_at": unix, "fonts": [ { "name": "…", "fontFamily": "wenfeng-…" } ] }
 *
 * Refresh asks the directory for status=published. The default list also
 * includes archived and offline fonts. A row that still carries a status
 * other than published is dropped. Before a row is saved or shown,
 * fontFamily is rewritten with the vendored storefront aliases in
 * data/catalog-allowlist.json. A family that is still not on that list is
 * dropped. The manual family text field is not filtered by this list. The
 * file is vendored for now; the plugin does not publish it.
 *
 * Page transients from older builds are not read.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores fontFamily names for the settings screen.
 */

require_once __DIR__ . '/catalog/trait-wpfonts-catalog-api.php';
require_once __DIR__ . '/catalog/trait-wpfonts-catalog-sync.php';
require_once __DIR__ . '/catalog/trait-wpfonts-catalog-parse.php';

class WPFonts_Catalog {

	use WPFonts_Catalog_API_Trait;
	use WPFonts_Catalog_Sync_Trait;
	use WPFonts_Catalog_Parse_Trait;

	/**
	 * Catalog endpoint. Anonymous reads are allowed; a 401 is retried with the saved key.
	 *
	 * @var string
	 */
	const FONTS_URL = 'https://api.windfonts.com/v1/fonts';

	/**
	 * Directory status to request and to keep. The default list also returns archived and offline fonts.
	 *
	 * @var string
	 */
	const FONTS_STATUS = 'published';

	/**
	 * Path under the uploads base directory.
	 *
	 * @var string
	 */
	const SNAPSHOT_RELATIVE = 'wpfonts/catalog.json';

	/**
	 * Cron hook that rewrites the snapshot.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'wpfonts_catalog_refresh';

	/**
	 * One-shot hook that fills an empty snapshot after activation.
	 *
	 * @var string
	 */
	const BOOTSTRAP_HOOK = 'wpfonts_catalog_bootstrap';

	/**
	 * Transient that keeps a failed bootstrap from being queued on every request.
	 *
	 * @var string
	 */
	const BOOTSTRAP_LOCK = 'wpfonts_cat_bootstrap';

	/**
	 * Seconds to wait before queueing another bootstrap after a miss.
	 *
	 * @var int
	 */
	const BOOTSTRAP_RETRY = 3600;

	/**
	 * About thirty days. There is no core monthly schedule.
	 *
	 * @var int
	 */
	const MONTH_INTERVAL = 2592000;

	/**
	 * HTTP timeout in seconds. A directory page often needs longer than a few
	 * seconds. A failed request still leaves the previous snapshot.
	 *
	 * @var int
	 */
	const TIMEOUT = 30;

	/**
	 * Minimum seconds between manual refreshes.
	 *
	 * @var int
	 */
	const REFRESH_COOLDOWN = 60;

	/**
	 * Transient that stores the last manual-refresh timestamp.
	 *
	 * @var string
	 */
	const REFRESH_KEY = 'wpfonts_cat_refresh';

	/**
	 * Stop after this many pages instead of writing a truncated snapshot.
	 *
	 * @var int
	 */
	const MAX_PAGES = 100;

	/**
	 * Vendored storefront families and aliases, relative to the plugin root.
	 *
	 * Source of truth is fonts-front. The live directory is still fetched,
	 * then filtered through this file before the snapshot is saved or shown.
	 *
	 * @var string
	 */
	const ALLOWLIST_RELATIVE = 'data/catalog-allowlist.json';

	/**
	 * Parsed storefront shield. Null until the vendored JSON is read.
	 *
	 * @var array{families:array<string,bool>,aliases:array<string,string>}|null
	 */
	private static $shield = null;

	/**
	 * Absolute path of the vendored storefront allowlist.
	 *
	 * @return string
	 */
	public static function allowlist_path() {
		return dirname( __DIR__ ) . '/' . self::ALLOWLIST_RELATIVE;
	}
}
