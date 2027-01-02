=== Foldship ===
Contributors: frankloong
Tags: notion, sync, database, blog, gutenberg
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.16.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Write in Notion, publish on WordPress. Syncs all 10 database views, blocks, subpages, media, formulas, and webhooks — no middleware or paywalls.

== Description ==
Foldship turns Notion databases into WordPress posts, and Notion pages with subpages into structured handbooks or knowledge bases. Paste your Notion API token, pick what to publish, and keep writing in Notion. Your site talks to Notion directly, with no third-party relay and no paid add-ons.

*Syncing*

* Runs every 10 minutes by default, on demand, via WP-CLI, or right away through Notion webhooks
* Fetches only changed pages, in checkpointed background steps that survive PHP timeouts, rate limits, and crashes
* Preview a sync before it changes anything
* Clears changed pages from popular caching plugins such as WP Rocket, LiteSpeed Cache, and W3 Total Cache

*Content and views*

* Headings, lists, tables, toggles, callouts, columns, tabs, synced blocks, bookmarks, and embeds, nested to any depth, as clean HTML or native Gutenberg blocks
* All 10 database views (table, board, gallery, list, calendar, timeline, chart, map, form, dashboard) with Notion's filters, sorts, groups, colors, and view tabs
* `[foldship_database]` embeds a Notion database on any page; `[foldship_nav]` adds a collapsible knowledge base menu
* Highlighted code, KaTeX math and chemistry, and Mermaid diagrams, loaded only on posts that use them
* Notion images and files are saved to the Media Library before their links expire, with optional WebP conversion and generated title covers

*Fields and integrations*

* Maps title, slug, status, date, author, excerpt, categories, tags, featured image, password, and more
* Custom fields, ACF, Meta Box, Pods, JetEngine, custom taxonomies, and custom post types
* WooCommerce products with price, sale price, SKU, stock, and gallery
* Yoast SEO, All in One SEO, Rank Math, SEOPress, and The SEO Framework
* Polylang and WPML translations
* Multiple databases and pages, each with its own post type, property names, and filters

*Control and safety*

* Can adopt existing posts by matching slug (off by default), and adds 301 redirects when a slug or parent changes in Notion
* Posts go to the trash (or back to draft) only when Notion confirms that the page is in the trash; failed API calls never delete content
* Webhooks are verified with a secret path token and an HMAC-SHA256 signature
* WP-CLI commands, Site Health checks, failure emails, and alerts for Slack, Discord, Lark, WeCom, DingTalk, and Telegram
* AI assistants can preview, sync, and publish through the WordPress Abilities API (6.9+) and the MCP Adapter plugin
* Admin screens in 24 languages, including RTL

Foldship is an independent open-source project and is not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation.

== Installation ==
1. Install Foldship via **Plugins → Add New** (or upload the ZIP file) and activate it.
2. In Notion, create a connection under **Developer connections** (https://app.notion.com/developers/connections) and copy its API token from **Configuration**.
3. Under **Content access**, select the databases and pages you want to publish.
4. In WordPress, open **Foldship**, paste the token, choose what to publish, and click **Connect and sync**.

Website & demo: https://foldship.frankloong.com · Docs: [English](https://github.com/Frank-Loong/Foldship/blob/main/docs/Wiki.md) · [中文](https://github.com/Frank-Loong/Foldship/blob/main/docs/Wiki.zh_CN.md)

== Frequently Asked Questions ==
= Why didn't a page publish publicly? =
By default, only pages whose status is "Published", "Public", "Live", or a Chinese equivalent go live; others are saved as drafts. Change the status values under **Fields**. **Overview** shows the exact error for any page that failed to import.

= What happens if I edit a synced post in WordPress? =
Notion is the source of truth. The next sync overwrites the post body and mapped fields, and keeps comments and unmapped fields.

= Does Foldship modify anything in Notion? =
Only if you choose a property under **Fields → Address in Notion**. Foldship then writes each post's permalink to it and touches nothing else.

= What happens when I uninstall Foldship? =
Settings and logs are deleted. Synced posts and media stay unless you enable content removal under **Advanced** beforehand.

= Where is the source code? =
On GitHub, with tests and build scripts: https://github.com/Frank-Loong/Foldship

`assets/dist` is compiled from `src` via `npm ci && npm run build:assets`. `assets/vendor` holds unmodified copies of [KaTeX](https://github.com/KaTeX/KaTeX) and [Mermaid](https://github.com/mermaid-js/mermaid). Code highlighting uses [Prism](https://github.com/PrismJS/prism).

== External services ==
Foldship collects no telemetry. It connects to:

* **Notion**: your server calls `api.notion.com` with your API token to read pages and databases, downloads their files, and writes permalinks back if you enable that. [Terms](https://notion.notion.site/Terms-and-Privacy-28ffdd083dc3473e9c2da6ec011b58ac), [privacy](https://www.notion.com/trust/privacy-policy).
* **Linked websites**: for bookmark cards, your server loads the title, description, and image of the linked page. Visitors' browsers load external images directly unless you choose to copy them.
* **OpenStreetMap**: for Notion map views, visitors' browsers load tiles from `tile.openstreetmap.org`. [Tile policy](https://operations.osmfoundation.org/policies/tiles/), [privacy](https://osmfoundation.org/wiki/Privacy_Policy).
* **Embedded providers**: visitors' browsers load embedded videos and other embeds from their hosts, such as YouTube ([terms](https://www.youtube.com/t/terms), [privacy](https://policies.google.com/privacy)) or Vimeo ([terms](https://vimeo.com/terms), [privacy](https://vimeo.com/privacy)).
* **A CDN (optional)**: if enabled under Content, visitors' browsers load KaTeX and Mermaid from your chosen provider, such as jsDelivr ([terms](https://www.jsdelivr.com/terms)).
* **Notifications (optional)**: if you enter a webhook URL under Sync, your server sends it your site name and address, new post titles and links, and sync errors. The provider's terms apply, such as Slack ([terms](https://slack.com/terms-of-service), [privacy](https://slack.com/privacy-policy)) or Discord ([terms](https://discord.com/terms), [privacy](https://discord.com/privacy)).
* **Fonts for covers (optional)**: if you turn on generated covers, your server downloads Noto Sans once from Google Fonts (`fonts.gstatic.com`). [Terms](https://developers.google.com/fonts/terms), [privacy](https://policies.google.com/privacy).
* **Cloudflare R2 (optional)**: if you enter a Worker URL under Content, your server uploads new media to your own Cloudflare account and removes it when you delete it. [Terms](https://www.cloudflare.com/terms/), [privacy](https://www.cloudflare.com/privacypolicy/).
* **GitHub**: WordPress asks `api.github.com` twice a day for new releases, without sending your site's address. [Privacy](https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement).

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
= 2.16.3 =
* Fixed: Themes that style post lists and checkboxes no longer put bullets before to-dos or push their checkboxes out of line.

= 2.16.2 =
* Fixed: A database shared with NotionNext published the rows that set up that site. Menu, SubMenu, Notice, and Config rows are no longer published, and posts made from them move to the trash with the next sync.
* Fixed: Previewing a sync no longer saves revisions of the posts it would take over.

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

Earlier changes: [full changelog](https://github.com/Frank-Loong/Foldship/blob/main/CHANGELOG.md) and [releases](https://github.com/Frank-Loong/Foldship/releases)

== Upgrade Notice ==
= 2.16.2 =
Moves posts made from NotionNext menu, notice, and configuration rows to the trash.

= 2.16.0 =
Lists recently updated posts in Overview and explains why an initial sync saved pages as drafts.

= 2.15.0 =
Preserves literal HTML entities in text and code, and adds remote page ingestion. Existing posts refresh once.
