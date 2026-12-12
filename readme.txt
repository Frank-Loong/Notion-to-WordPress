=== Notion-to-WordPress ===
Contributors: Frank-Loong
Donate link: https://github.com/Frank-Loong/Notion-to-WordPress
Tags: notion, import, sync, api, math, mermaid, cms, webhook, incremental
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.0.0-beta.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

== Description ==
Notion-to-WordPress syncs Notion databases to WordPress posts. Write in Notion,
publish on WordPress — no copy-pasting. Supports incremental sync, scheduled
sync and webhook sync.

**This is a beta release.** See "Known limitations" below before using it on a
production site.

*Sync modes*
* **Manual Sync** – on-demand, with progress reporting in the admin screen
* **Scheduled Sync** – WP-Cron with configurable intervals
* **Webhook Sync** – Notion events trigger a sync

*Core features*
* Incremental sync – only pages changed since the last run are processed
* Deletion detection – optionally removes posts whose Notion source is gone
* Visual field mapping – connect Notion properties to categories, tags, custom fields & featured image
* Rendering – KaTeX, mhchem, Mermaid, code blocks, tables, embeds
* Secure by design – nonce & capability checks, CSP, MIME/size validation
* Multilingual – English & Simplified Chinese ready
* Clean uninstall – optional wipe of settings, logs & imported posts

Need screenshots? See the GitHub README.

== Installation ==
1. Upload the ZIP to `/wp-content/plugins/` or install via **Plugins → Add New**.
2. Activate **Notion-to-WordPress**.
3. Open **Notion to WordPress** in the sidebar, paste your **Internal Integration Token** & **Database ID**.
4. Pick a **Sync schedule** (start with *Manual*) and save.

== Usage ==
* **Smart Sync** — incremental sync; only pages changed since the last run are processed
* **Manual Sync** — on-demand sync with progress reporting in the admin screen
* **Scheduled Sync** — WP-Cron background processing with configurable intervals
* **Webhook Sync** — Notion events trigger a sync
* **Field Mapping** — visual mapping interface for any Notion property to WP fields
* **Deletion Detection** — automatic cleanup of removed Notion pages

Detailed guides live in the [Wiki](https://github.com/Frank-Loong/Notion-to-WordPress/wiki).

== Frequently Asked Questions ==
= How does incremental sync work? =
The plugin records each page's `last_edited_time` and, on an incremental run,
asks Notion only for pages edited after the stored sync time. Unchanged pages
are not re-imported.

= Is my content safe with deletion detection? =
Deletion detection is **enabled by default** for scheduled and webhook syncs and
can be switched off per sync mode in the settings. Every deletion is written to
the plugin log, and posts carrying the `_notion_protect_from_deletion` meta
field are skipped. The plugin does not take its own backups — use your existing
WordPress backup solution, and switch deletion detection off if you are unsure.

= Math / Mermaid not rendered? =
Ensure your theme prints `wp_footer()` and doesn't block the assets.

= How to sync part of a database? =
Use a filtered view in Notion; the plugin respects it.

= What happens on uninstall? =
You can choose to remove all plugin data or keep imported posts.

== Known limitations ==
This is a beta release. The following have not been verified in a running
environment by the maintainers:

* **Scheduled sync timing** — the WP-Cron hook is registered, but an actual
  scheduled run has not been observed end to end.
* **Webhook delivery** — the REST route is registered and the handler is unit
  tested, but delivery from Notion's servers has not been exercised.
* **Multisite** — network activation code exists but has not been tested on a
  multisite install.
* **PHP versions** — the plugin has been run on PHP 8.2 only. PHP 8.0 and 8.3
  are covered by the unit-test matrix in CI, but have not been exercised in a
  real WordPress runtime.
* **Database engine** — the plugin has been run against SQLite only; MySQL and
  MariaDB have not been exercised.
* **Translations** — the bundled `.mo` files are not re-synced by the build.

== Changelog ==
= 2.0.0-beta.3 =
* Slimmed the framework core: removed the unused async scheduler, DI container
  and duplicate wrapper classes, and removed seven unused standalone service
  classes.
* Slimmed `Content_Converter.php` and `API.php`; consolidated the Webhook,
  Integrator, Import Coordinator, admin and uninstall code paths.
* Added a `Changelog` and `Known limitations` section to this file.

= 2.0.0-beta.2 and earlier =
See the commit history:
https://github.com/Frank-Loong/Notion-to-WordPress/commits

== Screenshots ==
1. Admin – Sync Dashboard
2. Settings – API & Schedule
3. Front-end – Rendered Content
4. Webhook – Setup Screen

== Chinese Readme (中文说明) ==
完整中文文档请参阅仓库中的 [README-zh_CN.md](https://github.com/Frank-Loong/Notion-to-WordPress/blob/dev/README-zh_CN.md)

== Support & Contribution ==
Issues, PRs, translations welcome!  
GitHub: https://github.com/Frank-Loong/Notion-to-WordPress

== License ==
This plugin is licensed under GPL v3 or later.