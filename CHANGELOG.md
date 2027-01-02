# Changelog

`readme.txt` lists the latest releases only, because WordPress.org may cut it after 10 KB. Versions before 2.2.0 are on the [Releases page](https://github.com/Frank-Loong/Foldship/releases).

## 2.16.4

* Fixed: Linked views in a database of their own lost their columns, groups, and dates.
* Fixed: A database with a view that Notion does not give out, such as a feed, appeared as empty. The other views are shown now.
* Fixed: Views without a name are labeled with their kind, and databases without a title no longer show “New database”.

## 2.16.3

* Fixed: Themes that style post lists and checkboxes no longer put bullets before to-dos or push their checkboxes out of line.

## 2.16.2

* Fixed: A database shared with NotionNext published the rows that set up that site. Menu, SubMenu, Notice, and Config rows are no longer published, and posts made from them move to the trash with the next sync.
* Fixed: Previewing a sync no longer saves revisions of the posts it would take over.

## 2.16.1

* Changed: Updated plugin copy and docs to match Notion's renamed **Developer connections** (formerly internal integrations).
* Changed: When Notion rejects an API token, Foldship now notes that it may have expired and links to where to create a new one.

## 2.16.0

* New: Overview lists the most recently updated posts with links to both WordPress and Notion.
* New: When an initial sync saves everything as drafts, Overview explains why and links straight to the status setting.
* New: Added a link to the updated Notion starter template (a paper-boat blog featuring a single showcase page with every supported block and all 10 database views).
* Changed: Sync progress indicator now animates a paper boat.
* Fixed: Pages containing linked database views now sync cleanly.
* Fixed: Nested numbered lists follow Notion's `1`, `a`, `i` numbering levels.
* Fixed: Three- and four-column layouts stay properly aligned instead of wrapping unevenly.

## 2.15.0

* New: Added a REST ingest endpoint so another machine (such as `foldship-engine`) can fetch Notion pages and push them to servers that can't reach Notion directly.
* Fixed: Literal HTML entities written in Notion (such as `&lt;`) are preserved instead of being decoded.
* Fixed: Attached filenames containing spaces or CJK characters display cleanly in database views.

## 2.14.0

* New: Optional auto-generated 1200×630 title covers for posts without a featured image, styled with the post title, primary category, and block-theme accent color (downloads Noto Sans once when enabled).

## 2.13.0

* New: WooCommerce product sync for price, sale price, SKU, stock, gallery images, and shop categories/tags.

## 2.12.0

* New: Optional Cloudflare R2 media storage via `foldship-edge`, plus a `foldship_store_file` filter for custom external storage (such as S3).
* New: `wp notion check` and the `foldship/check-page` ability inspect published posts as a visitor and flag missing content, broken media, or leftover Notion links.
* New: Telegram notifications and JetEngine custom field support.
* Improved: Incremental checks on large databases fetch only the properties needed for change detection.

## 2.11.0

* New: `[foldship_database]` shortcode embeds any configured Notion database on any WordPress page.
* New: Client-side search box for inline databases with 10+ rows, with initial 50-row paging on long lists.
* New: AI assistants can preview, sync, and publish pages through WordPress 6.9's Abilities API and the MCP Adapter plugin.

## 2.10.0

* New: Publish and error notifications for Slack, Discord, Lark, WeCom, DingTalk, or any custom webhook URL, with the `foldship_notification` filter.
* New: Native custom field formatting for Meta Box and Pods alongside Advanced Custom Fields.

## 2.9.0

* New: Combine multiple filter conditions per database, including "is not".
* New: Override mapped Notion property names on individual databases.
* New: Optional WebP conversion and 1920px width cap for new image uploads (off by default).
* Fixed: Page cache purging in FlyingPress; removed redundant explicit calls for Cloudflare, Nginx Helper, and Breeze since they detect updated posts automatically.
* Fixed: Table column sorting now compares underlying dates, numbers, and select options rather than formatted text.
* Improved: `[foldship_nav]` uses significantly fewer database queries on large sites.

## 2.8.0

* New: Automatic page cache purging after sync for WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, FlyingPress, SiteGround Speed Optimizer, Cache Enabler, Breeze, Nginx Helper, and Cloudflare (with `foldship_purge_cache` and `foldship_cache_purged` hooks).
* New: `[foldship_nav]` shortcode renders a collapsible, zero-JavaScript knowledge base navigation tree from synced subpage hierarchies.
* New: Client-side column sorting on inline Notion database tables (numeric, currency, percentage, and natural text sorting, with empty cells last).
* Performance: Concurrent batched API reads for multi-view inline databases, dashboard widgets, and multi-source schemas; batched attachment lookup queries during media prefetch; per-post ACF field lookup caching; and DNS/TLS session reuse across requests.
* Improved: Person properties with a missing display name fall back to email address (ready for Notion API `2026-12-01`), and English/Chinese documentation has been refreshed throughout.

## 2.7.0

* New: Filter which database rows get published by any Notion property, allowing multiple WordPress sites to share a single database.
* New: **Preview** on the Overview screen lists pending additions, updates, and checks before modifying anything.
* New: Automatic 301 redirects whenever a synced page or subpage changes its slug or parent in Notion.
* Improved: **Check for updates** queries GitHub directly, stays reliable behind slow WordPress.org links or rate-limited shared IPs, links to GitHub releases if another plugin disables updates, and shows clear failure reasons.

## 2.6.1

* Fixed: Custom plugin language selection under **Advanced** now holds consistently even when other plugins load translations, and no longer affects other plugins' locales.

## 2.6.0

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

## 2.3.1

* Fixed: Block anchor links now work reliably across themes that rewrite heading IDs, pre-6.7 Gutenberg list items, and block-only links.
* Improved: Bookmarks pointing to synced Notion pages convert into direct site links, inline dates follow your WordPress date/time format, and **Show all views** supports up to 20 views.
* Note: The first sync after upgrading re-imports pages once to apply updated markup.

## 2.3.0

* New: Customizable status keywords (including checkbox statuses) and an option to leave unfinished pages out of WordPress completely.
* New: Frontend admin bar shortcuts (**Edit in Notion** and **Update from Notion**) and email alerts if Notion is unreachable for 24 hours.
* Performance: One-third fewer database queries during sync, roughly 2x faster imports on 10,000-post sites, and half the CSS on posts without inline databases.

## 2.2.1

* Fixed: Uncomputable Notion formulas/rollups no longer overwrite existing post fields with empty values, charts with missing data gaps render properly, and Mermaid diagrams keep legible contrast in dark themes.

## 2.2.0

* New: Full plugin internationalization with Simplified Chinese included, direct switching between GitHub and WordPress.org editions, and standardized `foldship_` developer hooks.
