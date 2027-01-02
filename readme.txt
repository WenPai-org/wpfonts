=== WPFonts ===
Contributors: wenpai
Tags: fonts, typography, font-library, chinese, cjk
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

System font stacks, plus an optional Windfonts CDN link and local font package manager.

== Description ==

WPFonts adds Chinese, English, Japanese, and Korean system font stacks to the WordPress Font Library. Those stacks use fonts already installed on each visitor's device. The collections are named 系统 · 中文, 系统 · 英文, 系统 · 日文, and 系统 · 韩文.

Version 1.3.0 can print one allowlisted Windfonts stylesheet for each confirmed cloud face. Settings can also assign an enabled package or a confirmed cloud face to body text, headings, and a site Chinese fallback. The fallback is appended to Latin stacks, including `.has-*-font-family` rules, by plugin CSS and a filter on the generated global stylesheet. That path does not edit theme.json or the user Global Styles post. The CDN is off until a site owner turns it on and a server-side key check succeeds. The API key is not printed in HTML, and it is not included in a settings export. The plugin does not upload font files, slice them, or pull CSS into PHP. Settings pick fontFamily values from a local JSON snapshot of the app.windfonts.com directory. Opening settings does not call that directory. A new install queues one immediate snapshot refresh when none exists yet. Enabled on-site packages and every confirmed cloud face are registered in the Font Library and copied into user Global Styles, so they show under Typography. Removing one cloud face, or disabling a package, removes only that WPFonts entry. System font collections can be turned off per language. The plugin does not edit theme files, and uninstall does not delete Global Styles. A package can also be installed, replaced, or deleted with WP-CLI (`wp fonts package`). After a successful install or replace, and before a package directory is removed, other plugins may listen for that change. This plugin does not upload the package anywhere else.

The public CSS URL needs a font name (`family`) or a project name. Without either, the front stays on system fonts. Servers are only cn.windfonts.com, hk.windfonts.com, and en.windfonts.com.

Family slugs stay language-prefixed (`cn-`, `en-`, `jp-`, `kr-`). Enabled on-site packages appear in the Font Library as 文风字体 (Windfonts in English), ahead of the system collections. Installing a package records `wenfeng-*` when the zip names `WF-*`, `windfonts-*`, or `wenfeng-*`, and rewrites that name into `local.css`. A zip that does not name a catalog family keeps its file name. The Font Library, the package list, and the block inspector show 文风· plus the font's own name, for example 文风·玄宗体. The package id and the CSS font-family stay `wenfeng-*`. Package directories already installed stay put. A stored name that is only a `wenfeng-*`, `WF-*`, or `windfonts-*` token is replaced with that visible name. The id is not renamed, and `local.css` is not rewritten again. 文风云 is unchanged. A confirmed catalog face appears there too, and both are copied into user Global Styles. Settings still call the installable packages 文风字体包. The block inspector has a thin 文派字库 panel for the current block. It does not add an admin-bar item.

The native WordPress 5.8+ `Update URI` updater contacts `https://updates.wenpai.net/api/v1` from WordPress admin, WP-Cron, or WP-CLI. It is not loaded during ordinary front-end page views.

== Installation ==

1. Install and activate WPFonts on WordPress 6.5 or later.
2. Use a block theme and open Appearance > Editor > Styles > Typography > Fonts to install a system stack.
3. Optional: open Settings > 字库 to turn on the Windfonts CDN. The page brand stays 文派字库.

On multisite, activate per site or network-wide. CDN settings are stored per site.

== Frequently Asked Questions ==

= Does WPFonts download or host fonts? =

The system stacks do not. When the CDN is on and the key check passed, the visitor's browser requests one allowlisted stylesheet. The plugin does not store that CSS.

= Does deactivation remove typography choices? =

No. Global Styles belong to WordPress. Deactivation does not delete them. Uninstall deletes the WPFonts settings, API key, package list, and the catalog snapshot at uploads/wpfonts/catalog.json. It does not delete installed font package files.

= Does WPFonts work with classic themes? =

The collections target the WordPress Font Library. The CDN link is a normal front-end stylesheet and does not require a block theme. A block theme is still required for the Font Library screens.

== Changelog ==

= 1.3.0 =

* Finalize version 1.3.0 (continuing monotonically after v1.2.0 and online 1.1.0), unify header and `Update URI: https://updates.wenpai.net`, and refresh `languages/wpfonts.pot` for all gettext calls.
* Set the Settings submenu label to 字库 while keeping the shell brand 文派字库, footer `WPFonts 1.3.0` with one documentation link (`https://wpcy.com/fonts`), and feedback link `https://wpcy.com/support`.
* Assign Chinese fonts from Settings after a package is enabled or a 文风云 face is confirmed. Keys on `wpfonts_settings` are `cjk_body`, `cjk_heading`, and `cjk_fallback`. Empty body and heading follow `cjk_fallback`. Stored values are `pkg:{package id}` or `cloud:{wenfeng-* token}`. The printed CSS name is the package family, or the confirmed cloud `css_face`.
* Keep two paths. 文风云 prints one allowlisted stylesheet for each confirmed cloud face. 文风字体包 hosts a package the site already downloaded, and serves that package's woff2 from this site. The paths do not depend on each other. The plugin does not upload font files to the Windfonts console, and it does not slice fonts.
* Store the font directory at `uploads/wpfonts/catalog.json` (with slim catalog gzip + ETag 304 and non-autoloaded option fallback when uploads are read-only). Opening settings does not call `app.windfonts.com`. WP-Cron refreshes the snapshot about once a month with a 30-second HTTP timeout. A failed refresh keeps the previous file. A new install queues one immediate refresh when none exists yet. Aliases from `data/catalog-allowlist.json` are applied, and non-published or unlisted families are filtered out while manual `wenfeng-*` tokens stay supported.
* Add `wfpack/v1.2` signed offline font package support (`.wfpack` alongside backward-compatible legacy `.zip`): 10-point archive security validation, offline Ed25519 signature verification via bundled production keyring (`data/wfpack-keys.json`, graceful SHA-256 fallback without `ext-sodium`), official HTTPS URL pull install with anti-SSRF allowlist, one-click installed package disk integrity check, WordPress Site Health integration, and `WPFonts_Zip_Guard` pre-extraction hardening.
* Integrate the WindType responsive typography & accessibility bridge (`windtype-responsive.css`, `winda11y.js`), linked to installed `.wfpack` `windtype_ready` capabilities and restricted strictly to official `cn`/`hk`/`en`/`jp.windfonts.com` hosts.
* On install, align the package id, the Font Library slug, and the Global Styles slug to `wenfeng-*` when metadata or the first `@font-face` names `WF-*`, `windfonts-*`, or `wenfeng-*`. `local.css` is rewritten so `font-family` matches, while `woff2` file names stay unchanged. Windfonts' own families (`文风原创` / `文风云系列` and names starting with `文风` / `Wenfeng`) display their native title without a `文风·` prefix (auto-healing legacy double-prefixed rows), while third-party open-source fonts carry the `文风·` prefix. CDN card/preview specimen URLs (`card.webp` / `preview.webp`) and package short aliases (`xxzt` to `xzt`, `syhtcjk` to `syhtsc`) are preserved.
* Fire `wpfonts_package_installed` (separating public `.css`/`.woff2` render assets from local `.json`/`.sig`/`.txt` attestation files for WPSSS object storage sync) and `wpfonts_package_deleted` lifecycle hooks, and expand WP-CLI (`wp fonts package install <path|url>`, `wp fonts package verify [slug]`, `delete`, `list`) and `wpfonts/*` Abilities.
* Register enabled on-site packages in the Font Library as 文风字体 (Windfonts in English) and confirmed cloud faces as 文风云, ahead of the system collections (系统 · 中文, 系统 · 英文, 系统 · 日文, 系统 · 韩文, each toggleable in Settings).
* Add a block inspector panel, 文派字库, for the current block without adding an admin-bar item. Copy active families into the user Global Styles post (`wp_global_styles`) without editing `theme.json`, and remove only owned entries when disabled. Uninstall does not delete Global Styles.
* Save multiple confirmed 文风云 faces, keeping any single legacy cloud face stored earlier. Support multi-region routing (`cn`, `hk`, `en`, `jp`, `auto`, `pro`), strict custom CNAME FQDN validation, conditional front-end loading, and precision dynamic subsetting with circuit-breaker recovery.
* Export and import enabled package metadata and confirmed cloud faces from Tools without exposing or accepting API keys. Print the fixed Windfonts license note (`CDN_LICENSE_NOTE`) alongside confirmed stylesheets without printing API keys in HTML.
* Require WordPress 6.5 and PHP 7.4, prefix every system font-family slug with `cn-`, `en-`, `jp-`, or `kr-`, allow per-site or network activation on multisite, and load `WPFonts_Updater` (delegated to WenPai Plugin Core `UpdaterClient`) only in `wp-admin`, WP-Cron, and WP-CLI.

= 1.2.0 =
* Register Chinese, English, Japanese, and Korean system font collections.
