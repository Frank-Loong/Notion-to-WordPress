<div align="center">

<img src="assets/icon.svg" width="96" height="96" alt="Foldship">

# Foldship

**Write in Notion. Publish on WordPress.**

Open-source Notion-to-WordPress sync that keeps every block, all 10 database views, nested subpages, and media intact. Direct to your site — no SaaS middleman, no expired images, no paywall.

[![Release](https://img.shields.io/github/v/release/Frank-Loong/Foldship?color=ea3f2b)](https://github.com/Frank-Loong/Foldship/releases)
[![Checks](https://img.shields.io/github/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/Frank-Loong/Foldship)](LICENSE)

[Try Live Demo](https://foldship.frankloong.com/demo?ref=github) · [Website](https://foldship.frankloong.com) · [Download](https://github.com/Frank-Loong/Foldship/releases/latest) · [User Guide](docs/Wiki.md) · [Supported Content](docs/CONTENT_COMPATIBILITY.md) · [Ecosystem](#the-foldship-family) · [中文](README-zh_CN.md)

<picture>
  <source media="(prefers-reduced-motion: reduce)" srcset="images/hero-still.webp">
  <source type="image/avif" srcset="images/hero.avif">
  <img src="images/hero.webp" alt="Side-by-side comparison of the same page in Notion and WordPress: text, lists, columns, tabs, code, math, media, embeds, and all 10 database views" width="100%">
</picture>

</div>

> [!TIP]
> **See it live in 10 seconds (nothing to install):** [Open the WordPress Playground demo](https://foldship.frankloong.com/demo?ref=github) in your browser and compare it side by side with [the original Notion page](https://frankloong.notion.site/4487544376be817d8c11e95cff526456). Every block and database view shown above is live inside that single post.

## Why Foldship?

Foldship runs inside your WordPress site and talks straight to Notion. Two things set it apart: inline databases arrive as the views you built in Notion, all 10 types of them, and the WooCommerce, ACF, SEO, multilingual, and webhook integrations are all part of the free, open-source plugin.

## How Foldship compares

*Competitor pricing and status checked on January 2, 2027.*

| Feature | Foldship | [Pagerail](https://wordpress.org/plugins/pagerail/) | [WP Sync for Notion](https://wpconnect.co/downloads/notion-wordpress-integration/) | [Notipo](https://notipo.com/) |
| :--- | :--- | :--- | :--- | :--- |
| **Pricing & license** | **Free & open source (GPL-3.0)** | Free plugin (GPL-2.0+), unlimited databases and rows; Pro add-on from $79, one-time | Free plugin (1 connection, pages only); Pro from $200/yr ($16.67/mo billed annually) or $20/mo | Open source (AGPL-3.0), free to self-host; hosted free tier (5 posts/mo), Pro $19/mo |
| **Architecture** | **WordPress plugin, direct to Notion** | WordPress plugin, direct to Notion | WordPress plugin, direct to Notion | Hosted SaaS or separate self-hosted app |
| **WordPress.org status** | Not listed yet | Listed | Free version temporarily closed, pending review | No plugin required |
| **Notion database views** | **Table, Board, Gallery, List, Calendar, Timeline, Chart, Map, Form (as a link), Dashboard** | Inline databases are skipped | Table only | Inline databases not supported |
| **Uploaded images** | **Saved and deduplicated in the WP Media Library (optional R2)** | Saved and deduplicated in the WP Media Library | Saved in the WP Media Library | Saved in the WP Media Library |
| **ACF, custom post types, SEO plugins** | **Included free** | Custom post types free; ACF, Yoast SEO and Rank Math in Pro | Pro | SEO metadata, categories and tags |
| **WooCommerce products, multilingual** | **Included free (Polylang, WPML)** | Not listed | Weglot and TranslatePress in Pro; WooCommerce not listed | Not listed |
| **Sync** | **Incremental, webhooks, crash-resumable** | Incremental, scheduled, resumable; webhooks in Pro | Manual or scheduled; instant sync in Pro | Triggered by a status change; instant webhooks in Pro |
| **Existing WordPress posts** | **Can be adopted by matching slug (optional)** | Can be adopted by slug or WP ID (optional) | Only updates posts it created | Not documented |
| **AI / MCP** | **WordPress Abilities API (6.9+ / 7.x) + MCP Adapter** | Not listed | Not listed | Built-in MCP server |

## Up and running in two steps

Paste your Notion API token, pick a database or page from the list, and click **Connect and sync**. Everything else comes pre-configured with sensible defaults.

<img src="images/demo-setup.webp" alt="Demo: pasting a Notion API token and syncing a full blog" width="100%">

**Already on NotionNext?** Foldship recognizes NotionNext's default property names (`type`, `title`, `status`, `slug`, `summary`, `category`, `tags`, `date`, `password`), so one database can feed both NotionNext and WordPress without renaming anything. If yours also holds `Menu` or `Notice` rows, add the condition `type` is `Post, Page` under **Only some pages** to keep them out of WordPress.

## All 10 database views, just like Notion

Inline and linked databases render as tables, boards, galleries, lists, calendars, timelines, charts, maps, forms, and dashboards, preserving your Notion filters, sorts, groups, and colors. Visitors can sort table columns, search databases with 10+ rows, and switch between up to 20 views in tabs when **Show all views** is on. Need a pricing table, roadmap, or team directory on a non-Notion page? Drop it anywhere with `[foldship_database]`.

<img src="images/demo-views.webp" alt="Demo: an inline Notion database rendered as gallery, board, table, calendar, timeline, chart, and dashboard" width="100%">

## Every block, nested to any depth

Columns, toggles, callouts, tabs, synced blocks, to-do lists, ~50-language Prism syntax highlighting, KaTeX math, chemistry (`\ce` / `\pu`), Mermaid diagrams, embeds, and PDFs all sync cleanly. Subpages publish as their own hierarchical WordPress pages (with a zero-JS `[foldship_nav]` sidebar tree), and internal links, including deep links to a specific block, resolve straight to your site and auto-expand any enclosing toggles or tabs.

<img src="images/published-page.webp" alt="A published WordPress post with a cover, callout, columns, to-do list, KaTeX math, highlighted code, and a table" width="100%">

## Built for real WordPress sites

- **Fields, CPTs & custom builders**: Map slugs, publish dates, authors, nested `Parent > Child` categories, tags, featured images, passwords, sticky flags, and comment toggles. Native support for custom post types, custom taxonomies, custom fields, **ACF**, **Meta Box**, **Pods**, and **JetEngine** — with per-database property overrides and multi-condition filters so several sites can share one database.
- **WooCommerce stores**: Sync Notion pages directly to WooCommerce products with price, sale price, SKU, gallery, and stock (sales in your store are never overwritten by a sync).
- **SEO & multilingual**: Writes directly to **Yoast SEO**, **All in One SEO**, **Rank Math**, **SEOPress**, and **The SEO Framework**, and links localized translations through **Polylang** or **WPML**.
- **AI assistants & chat alerts**: On WordPress 6.9+, Claude and other MCP clients can preview, sync, publish, and audit live pages via WordPress's Abilities API and [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/). Send publish and error notifications straight to **Slack**, **Discord**, **Lark**, **WeCom**, **DingTalk**, **Telegram**, or any custom webhook.

## Built to run unattended

- **Fast incremental sync**: Fetches only changed pages — every 10 minutes by default, on demand, via WP-CLI, or right away through Notion webhooks (including Notion button automations).
- **Checkpointed & crash-safe**: Short background steps survive PHP timeouts, rate limits, and server crashes, and a partial API read never overwrites a live post.
- **Strict deletion safety**: A post moves to trash (or draft) only when Notion explicitly confirms the page is trashed. Outages or revoked tokens never wipe your site, and restoring a page in Notion brings the post back with its URL and comments intact.
- **Permanent, lightweight media**: Notion's signed file URLs expire in about an hour, so uploaded images and attachments are deduplicated and mirrored once to your Media Library (or optionally to Cloudflare R2 via [foldship-edge](https://github.com/Frank-Loong/foldship-edge)). Optionally convert uploads to WebP (capped at 1920px) and auto-generate 1200×630 title covers for posts without a featured image.
- **Zero bloat**: No external accounts, no telemetry, no custom database tables. Popular page caches (WP Rocket, LiteSpeed, W3TC, FlyingPress, and more) purge automatically after changes, frontend assets load only on posts that need them, and the admin UI ships in 24 languages (including RTL).

## The Foldship family

One Notion rendering core, three ways to use it:

| Project | Best for | What it does |
| --- | --- | --- |
| **Foldship** *(this repo)* | WordPress sites | Full WordPress plugin: install one ZIP, paste your token, and get native Gutenberg/HTML output, WooCommerce, SEO, Polylang/WPML, and MCP support with zero external servers. |
| [**foldship-engine**](https://github.com/Frank-Loong/foldship-engine) | Hugo, Astro, VitePress, Ghost — or WP servers that can't reach Notion | Standalone, zero-dependency Go binary with the exact same 10-view renderer. Runs in GitHub Actions, cron, or locally, and can also push remotely to Foldship 2.15+. |
| [**foldship-edge**](https://github.com/Frank-Loong/foldship-edge) | Multi-site WordPress setups, low-traffic sites, or R2 media | Optional Cloudflare Worker with [one-click deploy](https://github.com/Frank-Loong/foldship-edge#setup), free for up to 50 sites on Cloudflare's free tier: lets them share one Notion connection through webhook fan-out, wakes `wp-cron.php` every 5 minutes, and can debounce rapid edits and host media on Cloudflare R2. |

## Quick install

Requires WordPress 6.0+ and PHP 8.0+.

1. Download `foldship-<version>.zip` from [Releases](https://github.com/Frank-Loong/Foldship/releases/latest) and upload it under **Plugins → Add New → Upload Plugin**.
2. In Notion, open [**Developer connections**](https://app.notion.com/developers/connections), create a connection, copy its API token from **Configuration**, and select your databases or pages under **Content access**.
3. Open **Foldship** in WordPress, paste the token, pick a source from the list, and click **Connect and sync**.

Updates show up under **Dashboard → Updates** just like any other plugin. See the [User Guide](docs/Wiki.md) for Notion templates, field mapping, webhooks, shortcodes, AI assistants, and troubleshooting.

> [!TIP]
> Running on an established site? Test your first sync on a staging site before connecting production. Coming from WP Sync for Notion? See the [migration guide](docs/MIGRATING_FROM_WP_SYNC.md) to adopt existing posts without duplicates.

## FAQ

**Does Foldship modify anything in Notion?**
No. Read-only access is all it needs. The one optional exception (off by default) is writing each published post's permalink back to a property you choose in Notion.

**What happens if I edit a synced post in WordPress?**
Notion is the single source of truth. The next sync updates the post body and any mapped properties while leaving comments and unmapped WordPress fields untouched.

**Does it work with my theme and editor?**
Yes. Store posts as clean HTML or native Gutenberg blocks. Styling inherits your theme's typography and adapts automatically to light and dark modes.

**What happens if I uninstall Foldship?**
Your posts and media stay intact by default. You can opt to delete synced content on uninstall under **Advanced**.

## Contributing

Bug reports, ideas, and pull requests are always welcome. If a translation reads awkwardly, or your language isn't listed yet, check [languages/README.md](languages/README.md). For local setup, hooks, REST endpoints, and tests, see the [Developer Guide](docs/DEVELOPER_GUIDE.md). Please report security issues privately via [SECURITY.md](SECURITY.md).

If Foldship saves you time, a star helps more people find it.

<!-- Bring this back at 100 stars:
[![Star history](https://api.star-history.com/svg?repos=Frank-Loong/Foldship&type=Date)](https://www.star-history.com/#Frank-Loong/Foldship&Date)
-->

## Credits

Inspired by [NotionNext](https://github.com/tangly1024/NotionNext), [Elog](https://github.com/LetTTGACO/elog), and [notion-content](https://github.com/pchang78/notion-content). Formulas, diagrams, and code highlighting are powered by [KaTeX](https://katex.org), [Mermaid](https://mermaid.js.org), and [Prism](https://prismjs.com).

<sub>[GPL-3.0](LICENSE) © Frank-Loong. Foldship is an independent open-source project and is not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation. Notion and WordPress are trademarks of their respective owners.</sub>
