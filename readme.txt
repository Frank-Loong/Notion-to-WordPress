=== Foldship ===
Contributors: frankloong
Tags: notion, sync, import, webhook, math
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.16.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Write in Notion, publish on WordPress. Syncs all 10 database views, blocks, subpages, media, formulas, and webhooks — no middleware or paywalls.

== Description ==
Foldship turns Notion databases into WordPress posts and turns Notion pages with subpages into structured handbooks or knowledge bases. Paste your Notion API token, pick what to publish, and keep writing in Notion. Your WordPress site stays in sync directly, with no third-party relay and no paid add-ons.

*Syncing*

* Runs every 10 minutes by default, on demand, via WP-CLI, or right away through Notion webhooks
* Incremental sync fetches only changed pages; edits made while a sync is running are caught by the next pass
* Checkpointed background steps survive PHP timeouts, Notion rate limits, and server crashes
* Clears cached pages after changes in WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, FlyingPress, SiteGround Speed Optimizer, and Cache Enabler

*Content & views*

* Full block fidelity: headings, lists, simple tables, toggles, callouts, columns, tabs, synced blocks, bookmarks, and embeds, nested to any depth
* Syntax-highlighted code for ~50 languages (Prism) with a one-click copy button
* KaTeX math, chemistry (`mhchem`), and Mermaid diagrams bundled locally and loaded only on posts that use them
* All 10 inline and linked database views (table with sortable columns, board, gallery, list, calendar, timeline, chart, map, form, and dashboard), preserving Notion filters, sorts, groups, colors, and multi-view tabs; databases with 10+ rows include search
* Embed any Notion database on any WordPress page with the `[foldship_database]` shortcode, refreshed automatically on sync
* Recursive subpages published as hierarchical WordPress pages, with a zero-JS `[foldship_nav]` shortcode for collapsible knowledge base navigation and automatic internal link and block-anchor rewriting
* Uploaded Notion images and files are mirrored once to the Media Library before their signed links expire; external images stay at their original URLs unless you opt to mirror them locally
* Optional WebP conversion and width capping (1920px) for new uploads to save disk space
* Optional auto-generated 1200×630 title covers for posts without a featured image
* Stores content as clean HTML or native Gutenberg blocks

*Fields & integrations*

* Maps title, slug, status, publish date, author, excerpt, nested categories, tags, featured image, password, sticky, and comments
* Supports custom fields, Advanced Custom Fields (ACF), Meta Box, Pods, JetEngine, custom taxonomies, and custom post types
* Syncs WooCommerce products with price, sale price, SKU, stock, and gallery; live store sales are never overwritten by a sync
* Writes SEO metadata directly to Yoast SEO, All in One SEO, Rank Math, SEOPress, and The SEO Framework
* Connects multilingual posts and translations with Polylang and WPML
* Connects multiple databases and standalone pages, each with its own post type, per-database property overrides, and multi-condition filters so several sites can share one Notion database

*Control & tooling*

* Customize publish, pending review, and private status keywords, or keep unfinished drafts out of WordPress completely
* Preview a sync before making changes
* Open or refresh a synced post from the frontend admin bar, post list, bulk actions, or block editor
* Automatic 301 redirects whenever a synced page or subpage changes slug or parent in Notion
* Protect individual posts from deletion, or adopt existing WordPress posts by matching slug (preserving revisions)
* Trigger page updates from a Notion button or automation, and optionally write published permalinks back to Notion
* Keep your API token out of the database via `FOLDSHIP_API_KEY` in `wp-config.php`
* Admin interface in 24 languages, including RTL locales
* WP-CLI support (`wp notion sync [--full] [--dry-run]`, `wp notion update`, `wp notion check`, `wp notion status`), Site Health checks, and email alerts if syncing stops working for 24 hours
* Send publish and error alerts to Slack, Discord, Lark, WeCom, DingTalk, Telegram, or any custom webhook URL
* AI assistants can preview, sync, publish, and audit pages through WordPress 6.9's Abilities API and the MCP Adapter plugin
* Optional open-source companions: [foldship-edge](https://github.com/Frank-Loong/foldship-edge) (Cloudflare Worker for multi-site webhooks, edit debouncing, cron, and R2 media) and [foldship-engine](https://github.com/Frank-Loong/foldship-engine) (standalone Go binary for remote WordPress pushing or static/Ghost sites)

*Safety*

* Posts are moved to trash (or switched to draft) only when Notion explicitly confirms the page is in the trash; failed API calls and revoked permissions never delete content
* Restoring a page in Notion brings the WordPress post back automatically
* Webhook endpoints verify a secret path token and HMAC-SHA256 signature (and optional IP allowlist); unsigned Notion button webhooks only pass the page ID so content is always fetched securely with your API token

Foldship is an independent open-source project and is not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation.

== Installation ==
1. Install Foldship via **Plugins → Add New** (or upload the ZIP file) and activate it.
2. In Notion, create a connection under **Developer connections** (https://app.notion.com/developers/connections) and copy its API token from **Configuration**.
3. Under **Content access**, select the databases and pages you want to publish.
4. In WordPress, open **Foldship**, paste the token, choose what to publish, and click **Connect and sync**.

Full documentation (English and Chinese) is available on GitHub:
https://github.com/Frank-Loong/Foldship/blob/main/docs/Wiki.md

== Frequently Asked Questions ==
= Why didn't a page publish publicly? =
By default, only pages whose status is "Published", "Public", "Live", or a Chinese equivalent publish live; other pages save as drafts. You can customize status values under **Fields**. Any pages that failed to import appear on the **Overview** screen with the exact error.

= What happens if I edit a synced post in WordPress? =
Notion is the single source of truth. The next sync overwrites the post body and mapped fields, while keeping comments and unmapped fields intact.

= Does Foldship modify anything in Notion? =
No, unless you explicitly configure a property under **Fields → Address in Notion**. When enabled, Foldship writes each published post's permalink to that column and touches nothing else.

= Can a network outage or revoked token delete my posts? =
No. A post is moved to trash (or draft) only when Notion explicitly reports the source page as trashed. You can also lock individual posts against deletion from the post editor.

= Which external services does Foldship connect to? =
* **Notion** (https://www.notion.so): Connects to `api.notion.com` using your connection's API token to read pages and databases, download uploaded files, and optionally write post permalinks back. Terms: https://notion.notion.site/Terms-and-Privacy-28ffdd083dc3473e9c2da6ec011b58ac · Privacy: https://www.notion.com/trust/privacy-policy
* **Linked websites**: When generating bookmark cards, your server fetches page metadata (title, description, preview image) from the linked URL. External images load directly in visitors' browsers unless you opt to mirror them locally.
* **OpenStreetMap**: Used only when rendering a Notion map view; visitors' browsers load map tiles from `tile.openstreetmap.org`. Tile policy: https://operations.osmfoundation.org/policies/tiles/ · Privacy: https://osmfoundation.org/wiki/Privacy_Policy
* **Embedded providers**: Videos and allowed embeds (such as YouTube or WordPress core oEmbed providers) load directly from their respective hosts in visitors' browsers.
* **A CDN (optional)**: Only when enabled under Content settings; visitors' browsers load KaTeX and Mermaid scripts from your chosen provider (such as jsDelivr, https://www.jsdelivr.com/terms/terms-of-use). By default, all assets are served locally from your own site.
* **Notifications (optional)**: Only when you enter a webhook URL under Sync; your server posts your site name, site URL, new post titles/links, and sync errors to that service. The provider's terms apply, such as Slack (https://slack.com/terms-of-service, https://slack.com/privacy-policy) or Discord (https://discord.com/terms, https://discord.com/privacy).
* **Fonts for covers (optional)**: Only when you turn on auto-generated covers; your server downloads Noto Sans (SIL Open Font License) once from Google Fonts (`fonts.gstatic.com`) and caches it locally. Visitors' browsers never connect to Google. Terms: https://developers.google.com/fonts/terms · Privacy: https://policies.google.com/privacy
* **File store (optional)**: Only when you enter an R2 Worker URL under Content; your server uploads new images and attachments there, and removes them when deleted from the Media Library. It runs on your own Cloudflare account (https://www.cloudflare.com/terms/, https://www.cloudflare.com/privacypolicy/).
* **GitHub** (https://github.com): WordPress queries `api.github.com` twice a day for new Foldship releases without transmitting your site URL. Privacy statement: https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement

Foldship collects no telemetry or usage analytics.

= What happens when I uninstall Foldship? =
Settings and logs are deleted automatically. Synced posts and media remain untouched unless you enable content removal under **Advanced** beforehand.

= Where is the source code? =
All source code, automated tests, and build scripts live on GitHub:
https://github.com/Frank-Loong/Foldship

Files in `assets/dist` are compiled from `src` via `npm ci && npm run build:assets`. Files in `assets/vendor` are unmodified upstream distributions of KaTeX (https://github.com/KaTeX/KaTeX) and Mermaid (https://github.com/mermaid-js/mermaid). Syntax highlighting uses Prism (https://github.com/PrismJS/prism).

== Screenshots ==
1. Paste your API token and pick a Notion database or page.
2. Overview showing sync status, counts, and recent runs.
3. An inline Notion database with a tab for each view.
4. A synced post featuring callouts, columns, KaTeX math, highlighted code, and a Mermaid diagram.
5. Automatic webhook verification token capture.

== Known limitations ==
* Notion does not report subpage edits in database queries, so scheduled syncs poll up to 100 subpages per run. Enable webhooks for instant subpage updates.
* Multisite: each subsite maintains its own independent Foldship settings.
* Notion forms open on Notion's website for submission.

== Changelog ==
= 2.16.1 =
* Changed: Updated plugin copy and docs to match Notion's renamed **Developer connections** (formerly internal integrations).
* Changed: When Notion rejects an API token, Foldship now notes that it may have expired and links to where to create a new one.

= 2.16.0 =
* New: Overview lists the most recently updated posts with links to both WordPress and Notion.
* New: When an initial sync saves everything as drafts, Overview explains why and links straight to the status setting.
* New: Added a link to the updated Notion starter template (a paper-boat blog featuring a single showcase page with every supported block and all 10 database views).
* Changed: Sync progress indicator now animates a paper boat.
* Fixed: Pages containing linked database views now sync cleanly.
* Fixed: Nested numbered lists follow Notion's `1`, `a`, `i` numbering levels.
* Fixed: Three- and four-column layouts stay properly aligned instead of wrapping unevenly.

= 2.15.0 =
* New: Added a REST ingest endpoint so another machine (such as `foldship-engine`) can fetch Notion pages and push them to servers that can't reach Notion directly.
* Fixed: Literal HTML entities written in Notion (such as `&lt;`) are preserved instead of being decoded.
* Fixed: Attached filenames containing spaces or CJK characters display cleanly in database views.

= 2.14.0 =
* New: Optional auto-generated 1200×630 title covers for posts without a featured image, styled with the post title, primary category, and block-theme accent color (downloads Noto Sans once when enabled).

= 2.13.0 =
* New: WooCommerce product sync for price, sale price, SKU, stock, gallery images, and shop categories/tags.

= 2.12.0 =
* New: Optional Cloudflare R2 media storage via `foldship-edge`, plus a `foldship_store_file` filter for custom external storage (such as S3).
* New: `wp notion check` and the `foldship/check-page` ability inspect published posts as a visitor and flag missing content, broken media, or leftover Notion links.
* New: Telegram notifications and JetEngine custom field support.
* Improved: Incremental checks on large databases fetch only the properties needed for change detection.

= 2.11.0 =
* New: `[foldship_database]` shortcode embeds any configured Notion database on any WordPress page.
* New: Client-side search box for inline databases with 10+ rows, with initial 50-row paging on long lists.
* New: AI assistants can preview, sync, and publish pages through WordPress 6.9's Abilities API and the MCP Adapter plugin.

= 2.10.0 =
* New: Publish and error notifications for Slack, Discord, Lark, WeCom, DingTalk, or any custom webhook URL, with the `foldship_notification` filter.
* New: Native custom field formatting for Meta Box and Pods alongside Advanced Custom Fields.

= 2.9.0 =
* New: Combine multiple filter conditions per database, including "is not".
* New: Override mapped Notion property names on individual databases.
* New: Optional WebP conversion and 1920px width cap for new image uploads (off by default).
* Fixed: Page cache purging in FlyingPress; removed redundant explicit calls for Cloudflare, Nginx Helper, and Breeze since they detect updated posts automatically.
* Fixed: Table column sorting now compares underlying dates, numbers, and select options rather than formatted text.
* Improved: `[foldship_nav]` uses significantly fewer database queries on large sites.

= 2.8.0 =
* New: Automatic page cache purging after sync for WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, FlyingPress, SiteGround Speed Optimizer, Cache Enabler, Breeze, Nginx Helper, and Cloudflare (with `foldship_purge_cache` and `foldship_cache_purged` hooks).
* New: `[foldship_nav]` shortcode renders a collapsible, zero-JavaScript knowledge base navigation tree from synced subpage hierarchies.
* New: Client-side column sorting on inline Notion database tables (numeric, currency, percentage, and natural text sorting, with empty cells last).
* Performance: Concurrent batched API reads for multi-view inline databases, dashboard widgets, and multi-source schemas; batched attachment lookup queries during media prefetch; per-post ACF field lookup caching; and DNS/TLS session reuse across requests.
* Improved: Person properties with a missing display name fall back to email address (ready for Notion API `2026-12-01`), and English/Chinese documentation has been refreshed throughout.

= 2.7.0 =
* New: Filter which database rows get published by any Notion property, allowing multiple WordPress sites to share a single database.
* New: **Preview** on the Overview screen lists pending additions, updates, and checks before modifying anything.
* New: Automatic 301 redirects whenever a synced page or subpage changes its slug or parent in Notion.
* Improved: **Check for updates** queries GitHub directly, stays reliable behind slow WordPress.org links or rate-limited shared IPs, links to GitHub releases if another plugin disables updates, and shows clear failure reasons.

= 2.6.1 =
* Fixed: Custom plugin language selection under **Advanced** now holds consistently even when other plugins load translations, and no longer affects other plugins' locales.

= 2.6.0 =
* New: Publish standalone Notion pages together with their entire subpage hierarchy, no database required.
* New: Source picker automatically lists databases and pages shared with your integration key.
* New: Settings interface translated into 24 languages, including RTL support (Arabic, Persian, Hebrew, Urdu).
* New: Polylang and WPML integration for post languages and linked translations.
* New: Optional permalink write-back to a Notion URL or text property under **Fields**.
* New: Checkbox mapping for sticky posts and comment status, hierarchical `Parent > Child` categories, and All in One SEO support.
* New: Adopt existing WordPress posts by matching slug (preserving revisions), support Pending Review status, trigger updates from Notion buttons/automations, and define `FOLDSHIP_API_KEY` in `wp-config.php`.
* New: Instant GitHub update check under **Help → Check for updates**.
* Improved: Changing a page's post type in Notion now updates existing posts too; Notion user groups in person properties no longer block author matching.
* Note: If you configured webhooks prior to 2.2, double-check that the URL in Notion matches **Sync**.

= 2.3.1 =
* Fixed: Block anchor links now work reliably across themes that rewrite heading IDs, pre-6.7 Gutenberg list items, and block-only links.
* Improved: Bookmarks pointing to synced Notion pages convert into direct site links, inline dates follow your WordPress date/time format, and **Show all views** supports up to 20 views.
* Note: The first sync after upgrading re-imports pages once to apply updated markup.

= 2.3.0 =
* New: Customizable status keywords (including checkbox statuses) and an option to leave unfinished pages out of WordPress completely.
* New: Frontend admin bar shortcuts (**Edit in Notion** and **Update from Notion**) and email alerts if Notion is unreachable for 24 hours.
* Performance: One-third fewer database queries during sync, roughly 2x faster imports on 10,000-post sites, and half the CSS on posts without inline databases.

= 2.2.1 =
* Fixed: Uncomputable Notion formulas/rollups no longer overwrite existing post fields with empty values, charts with missing data gaps render properly, and Mermaid diagrams keep legible contrast in dark themes.

= 2.2.0 =
* New: Full plugin internationalization with Simplified Chinese included, direct switching between GitHub and WordPress.org editions, and standardized `foldship_` developer hooks.

Earlier releases: https://github.com/Frank-Loong/Foldship/releases

== Upgrade Notice ==
= 2.16.0 =
Lists recently updated posts in Overview and explains why an initial sync saved pages as drafts.

= 2.15.0 =
Preserves literal HTML entities in text and code, and adds remote page ingestion. Existing posts refresh once.

= 2.14.0 =
Optional auto-generated title covers for posts without a featured image.

= 2.13.0 =
Sync WooCommerce products (price, SKU, stock, and gallery) directly from Notion.

= 2.12.0 =
Optional Cloudflare R2 storage, live page health checks, Telegram & JetEngine support, and leaner queries on large databases.

= 2.11.0 =
Embed Notion databases anywhere with `[foldship_database]`, search long databases, and publish via AI assistants (MCP).

= 2.10.0 =
Chat notifications for Slack/Discord/Lark/WeCom/DingTalk and native Meta Box & Pods support.

= 2.9.0 =
Multi-condition database filters, per-database property overrides, optional WebP image compression, and improved table sorting.

= 2.8.0 =
Automatic cache purging after sync, `[foldship_nav]` knowledge base navigation, sortable inline database tables, and faster multi-view/media syncs.

= 2.7.0 =
Filter database rows by any Notion property, preview syncs before running, keep moved page URLs redirecting automatically, and enjoy more reliable update checks.

= 2.6.1 =
Fixes plugin language isolation on multilingual admin dashboards.

= 2.6.0 =
Sync standalone page hierarchies, pick sources from a list, link Polylang/WPML translations, and use Foldship in 24 languages.

= 2.3.1 =
Reliable block deep links across all themes and localized inline dates. The first sync after updating refreshes posts once.

= 2.3.0 =
Custom publish statuses, option to skip unfinished drafts, frontend admin bar shortcuts, and faster syncs on large sites.

== Chinese Readme (中文说明) ==
完整中文文档请参阅仓库中的 [README-zh_CN.md](https://github.com/Frank-Loong/Foldship/blob/main/README-zh_CN.md)
