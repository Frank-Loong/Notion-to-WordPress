=== Foldship ===
Contributors: frankloong
Tags: notion, sync, import, webhook, math
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.16.2
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Write in Notion, publish on WordPress. Syncs databases, views, subpages, media, formulas, and webhooks directly, with no middleware or paywalls.

== Description ==
Foldship turns Notion databases into WordPress posts and turns Notion pages with subpages into structured handbooks or knowledge bases. Paste the API token of your Notion connection, pick what to publish, and keep writing in Notion. Your WordPress site stays in sync automatically, with no third-party relay in between.

*Syncing*

* Runs every 10 minutes by default, on demand, via WP-CLI, or near-instantly through Notion webhooks
* Incremental sync fetches only changed pages; edits made while a sync is running are caught by the next pass
* Checkpointed background steps survive PHP timeouts, Notion rate limits, and server crashes
* Clears cached pages after changes in WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, FlyingPress, SiteGround Speed Optimizer, and Cache Enabler

*Content & views*

* Full block fidelity: headings, lists, simple tables, toggles, callouts, columns, tabs, synced blocks, bookmarks, and embeds, nested to any depth
* Syntax-highlighted code for ~50 languages (Prism) with a one-click copy button
* KaTeX math, chemistry (`mhchem`), and Mermaid diagrams bundled locally and loaded only on posts that use them
* All 10 inline database views (table with sortable columns, board, gallery, list, calendar, timeline, chart, map, form, and dashboard), preserving Notion filters, sorts, groups, colors, and multi-view tabs; longer databases can be searched
* Shows a Notion database on any page with the `[foldship_database]` shortcode, updated by every sync
* Recursive subpages published as hierarchical WordPress pages, with a `[foldship_nav]` shortcode for collapsible knowledge base navigation and automatic internal link/block-anchor rewriting
* Uploaded Notion images and files are mirrored once into the Media Library before their signed links expire; external images stay at their original URLs unless you choose to store them locally
* Optionally converts new images to WebP and limits their width to save space
* Optionally makes a cover with the title for posts without an image
* Stores content as clean HTML or native Gutenberg blocks

*Fields & integrations*

* Maps title, slug, status, publish date, author, excerpt, nested categories, tags, featured image, password, sticky, and comments
* Supports custom fields, Advanced Custom Fields (ACF), Meta Box, Pods, JetEngine, custom taxonomies, and custom post types
* Publishes WooCommerce products with price, sale price, SKU, stock, and gallery; sales are never undone by a sync
* Writes SEO metadata directly to Yoast SEO, All in One SEO, Rank Math, SEOPress, and The SEO Framework
* Connects multilingual posts and translations with Polylang and WPML
* Connects multiple databases and standalone pages, each with its own post type, property names, and conditions, so several sites can share one Notion database

*Control & tooling*

* Customize publish, pending review, and private status keywords, or keep unfinished drafts out of WordPress completely
* Preview a sync before making changes
* Open or refresh a synced post from the frontend admin bar, post list, bulk actions, or block editor
* Automatic 301 redirects whenever a synced page or subpage changes slug or parent in Notion
* Protect individual posts from deletion, or adopt existing WordPress posts by matching slug (preserving revisions)
* Trigger page updates from a Notion button or automation, and optionally write published permalinks back to Notion
* Keep your API key out of the database via `FOLDSHIP_API_KEY` in `wp-config.php`
* Admin interface in 24 languages, including RTL locales
* WP-CLI support (`wp notion sync [--full] [--dry-run]`, `wp notion update`, `wp notion check`, `wp notion status`), Site Health checks, and email alerts if syncing stops working for 24 hours
* Announce new posts and sync problems in Slack, Discord, Lark, WeCom, DingTalk, Telegram, or at an address of your own
* AI assistants can preview, sync, and publish pages through the Abilities API of WordPress 6.9 and the plugin MCP Adapter

*Safety*

* Posts are moved to trash (or switched to draft) only when Notion explicitly confirms the page is in the trash; failed API calls and revoked permissions never delete content
* Restoring a page in Notion brings the WordPress post back automatically
* Webhook endpoints verify a secret path token and HMAC-SHA256 signature (and optional IP allowlist); unsigned Notion button webhooks only pass the page ID so content is always fetched securely with your API key

Foldship is an independent open-source project and is not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation.

== Installation ==
1. Install Foldship via **Plugins → Add New** (or upload the ZIP file) and activate it.
2. In Notion, create a connection under **Developer connections** (https://app.notion.com/developers/connections) and copy its API token from **Configuration**.
3. Under **Content access** of the connection, choose the databases and pages to publish.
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
* **Notion** (https://www.notion.so): Connects to `api.notion.com` using the API token of your connection to read pages/databases, download uploaded files, and optionally write post permalinks back. Terms: https://notion.notion.site/Terms-and-Privacy-28ffdd083dc3473e9c2da6ec011b58ac · Privacy: https://www.notion.com/trust/privacy-policy
* **Linked websites**: When generating bookmark cards, your server fetches page metadata (title, description, preview image) from the linked URL. External images load directly in visitors' browsers unless you opt to mirror them locally.
* **OpenStreetMap**: Used only when rendering a Notion map view; visitors' browsers load map tiles from `tile.openstreetmap.org`. Tile policy: https://operations.osmfoundation.org/policies/tiles/ · Privacy: https://osmfoundation.org/wiki/Privacy_Policy
* **Embedded providers**: Videos and allowed embeds (such as YouTube or WordPress core oEmbed providers) load directly from their respective hosts in visitors' browsers.
* **A CDN (optional)**: Only when enabled under Content settings; visitors' browsers load KaTeX and Mermaid scripts from your chosen provider (such as jsDelivr, https://www.jsdelivr.com/terms/terms-of-use). By default, all assets are served locally from your own site.
* **Notifications (optional)**: Only when you enter an address under Sync, your server sends it the site name and address, titles and links of new posts, and sync errors. The terms of the service you choose apply, such as Slack (https://slack.com/terms-of-service, https://slack.com/privacy-policy) or Discord (https://discord.com/terms, https://discord.com/privacy).
* **Fonts for covers (optional)**: Only when you turn on covers for posts without an image, your server downloads a font (Noto Sans, SIL Open Font License) once from Google Fonts (`fonts.gstatic.com`) and keeps it. Visitors' browsers do not connect to Google. Terms: https://developers.google.com/fonts/terms · Privacy: https://policies.google.com/privacy
* **File store (optional)**: Only when you enter an address under Content, your server uploads new images and attachments to it, and deletes them there when you delete them in the media library. It belongs to your own Cloudflare account (https://www.cloudflare.com/terms/, https://www.cloudflare.com/privacypolicy/).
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
= 2.16.2 =
* Fixed: A database shared with NotionNext published the rows that set up that site. Menu, SubMenu, Notice, and Config rows are no longer published, and posts made from them move to the trash with the next sync.

= 2.16.1 =
* Changed: All texts and the guide follow Notion's new developer connections, which used to be called integrations.
* Changed: When Notion refuses the key, Foldship says that it may have expired, and where to get a new one.

= 2.16.0 =
* New: The overview lists the posts that changed last, with links to the post and to its page in Notion.
* New: When a sync has saved everything as drafts, the overview says why, and leads to the setting.
* New: A link to the Notion template in the first steps. The template is new as well: a small blog about paper boats, with one article that shows every kind of content Foldship can publish.
* Changed: A paper boat shows how far a sync has come.
* Fixed: A page with a linked view of a database could not be synced.
* Fixed: Numbered lists inside each other now count 1, a, i, like in Notion.
* Fixed: Three columns could appear as two and one.
* Fixed: Four columns could appear as three and one. They now stand in one row, or two by two.

= 2.15.0 =
* New: A REST endpoint takes pages from a program on another machine, for servers that cannot reach Notion. See the developer guide.
* Fixed: HTML entities written in Notion, such as `&lt;` in an article about HTML, appeared as the characters they stand for.
* Fixed: Names of attached files with spaces or Chinese characters were hard to read in databases.

= 2.14.0 =
* New: Covers for posts without an image, 1200 × 630 pixels, with the title, category, and theme color. This is off by default, and a font is downloaded when you turn it on.

= 2.13.0 =
* New: WooCommerce products. Price, sale price, SKU, stock, and more images come from Notion, and categories and tags go to those of the shop.

= 2.12.0 =
* New: Images and attachments can be stored in Cloudflare R2 with foldship-edge, or elsewhere with the `foldship_store_file` filter.
* New: `wp notion check` and the ability `foldship/check-page` open published posts like a visitor, and list what is wrong with them.
* New: Notifications in Telegram, and custom fields made with JetEngine.
* Improved: When Foldship checks a large database for changes, it reads only the properties it needs.

= 2.11.0 =
* New: The `[foldship_database]` shortcode shows a Notion database on any page. Choose the databases under Content.
* New: Visitors can search databases with 10 or more rows. Long lists show 50 rows at first.
* New: AI assistants can preview a sync, run it, and publish a page, through the Abilities API of WordPress 6.9 and the plugin MCP Adapter.

= 2.10.0 =
* New: Messages about published posts and sync problems in Slack, Discord, Lark, WeCom, DingTalk, or at an address of your own, with the `foldship_notification` filter.
* New: Custom fields made with Meta Box and Pods are supported, like those of Advanced Custom Fields.

= 2.9.0 =
* New: Several conditions can decide which pages of a database are published, including "is not".
* New: A database can have property names of its own, where it calls them differently from the others.
* New: New images can be converted to WebP and limited to a width of 1920 pixels. This is off by default.
* Fixed: Clearing the page cache had no effect in FlyingPress. The Cloudflare plugin, Nginx Helper and Breeze are no longer listed, because they notice changed posts on their own.
* Fixed: Tables are sorted by the actual date, number or option of a column, not by the text shown.
* Improved: `[foldship_nav]` needs far fewer database queries on large sites.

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
= 2.16.2 =
Moves posts made from NotionNext menu, notice, and configuration rows to the trash.

= 2.16.0 =
Shows recently updated posts, and explains why a first sync has made drafts.

= 2.15.0 =
Fixes HTML entities in text and code. Posts are refreshed once.

= 2.14.0 =
Can make covers for posts without an image.

= 2.13.0 =
Publishes WooCommerce products from Notion.

= 2.12.0 =
Stores files in Cloudflare R2, checks published pages, supports Telegram and JetEngine, and reads less when it checks large databases.

= 2.11.0 =
Shows Notion databases on any page, lets visitors search them, and lets AI assistants publish.

= 2.10.0 =
Announces published posts and sync problems in a chat channel, and fills fields of Meta Box and Pods.

= 2.9.0 =
Combine conditions for the pages to publish, give a database property names of its own, and shrink new images. Fixes sorting by date in tables.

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
