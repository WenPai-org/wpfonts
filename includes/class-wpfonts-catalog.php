<?php
/**
 * Local Windfonts font catalog.
 *
 * The settings screen reads one local JSON snapshot and does not call the
 * remote directory on a normal render. WP-Cron refreshes that snapshot about
 * once a month. Refresh fetches the single-file slim catalog first using gzip
 * and ETag conditional requests, falling back to paginated /v1/fonts only when
 * the slim endpoint is unavailable. When uploads are not writable, the slim
 * snapshot falls back to a non-autoloaded WordPress option so sites never loop.
 *
 * Anonymous front-end requests never schedule or trigger catalog bootstrap.
 * Concurrent refreshes are coalesced by an atomic 5-minute in-flight mutex,
 * and background failures back off exponentially (1h -> 6h -> 24h).
 *
 * Snapshot path: wp-content/uploads/wpfonts/catalog.json
 * Shape: { "updated_at": unix, "fonts": [ { "name": "...", "fontFamily": "wenfeng-..." } ] }
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/catalog/trait-wpfonts-catalog-api.php';
require_once __DIR__ . '/catalog/trait-wpfonts-catalog-sync.php';
require_once __DIR__ . '/catalog/trait-wpfonts-catalog-guard.php';
require_once __DIR__ . '/catalog/trait-wpfonts-catalog-storage.php';
require_once __DIR__ . '/catalog/trait-wpfonts-catalog-parse.php';

/**
 * Stores fontFamily names for the settings screen.
 */
class WPFonts_Catalog {

	use WPFonts_Catalog_API_Trait;
	use WPFonts_Catalog_Sync_Trait;
	use WPFonts_Catalog_Guard_Trait;
	use WPFonts_Catalog_Storage_Trait;
	use WPFonts_Catalog_Parse_Trait;

	/**
	 * Single-file slim catalog endpoint fetched before paginated fallback.
	 *
	 * @var string
	 */
	const SLIM_URL = 'https://app.windfonts.com/data/fonts-list.json';

	/**
	 * Maximum decompressed response size for the single-file slim catalog (4 MB).
	 *
	 * @var int
	 */
	const SLIM_MAX_BYTES = 4194304;

	/**
	 * Paginated catalog fallback endpoint. Anonymous reads are allowed; a 401 is retried with the saved key.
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
	 * Non-autoloaded option storing the snapshot JSON when uploads are not writable.
	 *
	 * @var string
	 */
	const SNAPSHOT_OPTION = 'wpfonts_catalog_snapshot';

	/**
	 * Non-autoloaded option storing the last slim catalog ETag for 304 conditional GETs.
	 *
	 * @var string
	 */
	const ETAG_OPTION = 'wpfonts_catalog_etag';

	/**
	 * Non-autoloaded option persisting failure backoff state across cache flushes.
	 *
	 * @var string
	 */
	const BACKOFF_OPTION = 'wpfonts_catalog_backoff';

	/**
	 * Transient mirroring active failure backoff for fast reads.
	 *
	 * @var string
	 */
	const BACKOFF_TRANSIENT = 'wpfonts_cat_backoff';

	/**
	 * Exponential backoff durations in seconds (1h -> 6h -> 24h).
	 *
	 * @var int[]
	 */
	const BACKOFF_STEPS = array( 3600, 21600, 86400 );

	/**
	 * Atomic in-flight mutex key preventing concurrent catalog scans.
	 *
	 * @var string
	 */
	const INFLIGHT_LOCK = 'wpfonts_cat_inflight';

	/**
	 * Time-to-live in seconds for the atomic in-flight mutex (5 minutes).
	 *
	 * @var int
	 */
	const INFLIGHT_TTL = 300;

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
	 * Transient that keeps a bootstrap from being queued repeatedly within an hour.
	 *
	 * @var string
	 */
	const BOOTSTRAP_LOCK = 'wpfonts_cat_bootstrap';

	/**
	 * Non-autoloaded option mirroring BOOTSTRAP_LOCK when object cache drops transients.
	 *
	 * @var string
	 */
	const BOOTSTRAP_QUEUED_OPTION = 'wpfonts_cat_boot_queued';

	/**
	 * Seconds to wait before queueing another bootstrap after a queue attempt.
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
	 * HTTP timeout in seconds. A failed request still leaves the previous snapshot.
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
