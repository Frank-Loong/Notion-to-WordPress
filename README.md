<div align="center">

<img src="assets/icon.svg" width="96" height="96" alt="">

# Foldship

**Write in Notion. Publish on WordPress.**

[![Release](https://img.shields.io/github/v/release/Frank-Loong/Foldship?color=ea3f2b)](https://github.com/Frank-Loong/Foldship/releases)
[![Checks](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml/badge.svg)](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/Frank-Loong/Foldship)](LICENSE)

[Download](https://github.com/Frank-Loong/Foldship/releases/latest) · [Live demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint.json) · [User Guide](docs/Wiki.md) · [Supported Content](docs/CONTENT_COMPATIBILITY.md) · [Changelog](https://github.com/Frank-Loong/Foldship/releases) · [中文](README-zh_CN.md)

<picture>
  <source media="(prefers-reduced-motion: reduce)" srcset="images/hero-still.webp">
  <source type="image/avif" srcset="images/hero.avif">
  <img src="images/hero.webp" alt="The same page in Notion and in WordPress, side by side: text, lists, columns, tabs, code, math, media, embeds, and every database view" width="100%">
</picture>

</div>

Foldship is a free, open-source WordPress plugin that turns Notion databases into WordPress posts, or turns any Notion page with subpages into a structured handbook or knowledge base. Edit in Notion and your WordPress site stays in sync automatically. No copy-pasting, no third-party middleware, no paywalls.

Want a look first? The [live demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint.json) runs in your browser, with nothing to install, and opens an article that holds every kind of block in the film above. Compare it with [the page in Notion](https://frankloong.notion.site/4487544376be817d8c11e95cff526456).

## Up and running in two steps

Paste the API token of your Notion connection, pick a database or page from the list, and sync. Everything else works out of the box with sensible defaults.

<img src="images/demo-setup.webp" alt="Demo: pasting an API token and syncing a whole blog" width="100%">

## Database views, just like Notion

Inline databases render as tables, boards, galleries, lists, calendars, timelines, charts, maps, forms, and dashboards, keeping your Notion filters, sorts, groups, and colors. Visitors can sort table columns, search longer databases, and, with **Show all views** turned on, switch between views with tabs. You can also place a database on any page of your site with `[foldship_database]`.

<img src="images/demo-views.webp" alt="Demo: an inline Notion database rendered as gallery, board, table, calendar, timeline, chart, and dashboard" width="100%">

## Full fidelity for the rest of the page

Columns, toggles, callouts, tabs, synced blocks, to-do lists, syntax-highlighted code, KaTeX math, chemistry (`\ce` / `\pu`), Mermaid diagrams, embeds, and PDFs all sync cleanly, nested to any depth. Subpages publish as their own WordPress pages (with an optional `[foldship_nav]` sidebar tree), and internal links, including deep links to a specific block, resolve straight to your site.

<img src="images/published-page.webp" alt="A published WordPress post with a cover, a callout, columns, a to-do list, KaTeX math, highlighted code, and a table" width="100%">

## Built to run unattended

- **Fast incremental sync**: Only pages that actually changed are fetched (every 10 minutes by default, on demand, or right away via Notion webhooks).
- **Resilient and resumable**: Syncs run in short, checkpointed steps. Timeouts, rate limits, and PHP crashes pick up where they left off, and a partial read never overwrites a live post.
- **Safe deletion handling**: A post is trashed only when Notion explicitly confirms the page is in the trash. Restore the page in Notion and the WordPress post comes right back.
- **Permanent media**: Because Notion's signed S3 URLs expire in about an hour, uploaded images and files are downloaded to your WordPress Media Library once and deduplicated. External images stay at their original URLs unless you opt to mirror them. Posts without an image can get a cover with their title.
- **Your publishing workflow**: Map your own status names, route pages to pending review, or keep drafts out of WordPress completely. Popular page caches are purged automatically after changes, and you get an email alert if syncing ever breaks for a full day. New posts and problems can also be announced in Slack, Discord, Lark, WeCom, DingTalk, or Telegram.
- **Zero bloat**: No external accounts, no telemetry, no custom database tables. Frontend styles and scripts load only on posts that actually use them.

Slugs, publish dates, authors, nested categories, tags, featured images, passwords, sticky flags, and comment toggles all map cleanly from Notion properties. Foldship also supports custom fields (including Advanced Custom Fields, Meta Box, Pods, and JetEngine), custom taxonomies, custom post types, WooCommerce products with price and stock, SEO metadata (Yoast SEO, All in One SEO, Rank Math, SEOPress, The SEO Framework), and multilingual linking via Polylang or WPML.

AI assistants such as Claude can preview a sync, run it, and publish a page for you through WordPress's Abilities API and [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/).

The admin interface is translated into 24 languages, including RTL support.

## Quick install

Requires WordPress 6.0+ and PHP 8.0+.

1. Download `foldship-<version>.zip` from [Releases](https://github.com/Frank-Loong/Foldship/releases/latest) and upload it under **Plugins → Add New → Upload Plugin**.
2. In Notion, create a connection under [**Developer connections**](https://app.notion.com/developers/connections). Copy its API token from **Configuration**, and choose your databases and pages under **Content access**.
3. Open **Foldship** in WordPress, paste the token, pick a source from the list, and click **Connect and sync**.

Updates appear under **Dashboard → Updates** just like any other plugin. See the [User Guide](docs/Wiki.md) for Notion templates, field mapping, webhooks, shortcodes, AI assistants, and troubleshooting.

> [!TIP]
> Running on an established site? Test your first sync on a staging site before connecting production.

## FAQ

**Does Foldship modify anything in Notion?**
No. Read-only access is all it needs. The one optional exception (off by default) is writing each published post's permalink back to a property you choose in Notion.

**What happens if I edit a synced post in WordPress?**
Notion is the single source of truth. The next sync overwrites the post body and any mapped properties, while keeping comments and unmapped WordPress fields untouched.

**Does it work with my theme and editor?**
Yes. You can store posts as clean HTML or native Gutenberg blocks. Styling inherits your theme's typography and adapts automatically to light and dark modes.

**What happens if I uninstall Foldship?**
Your posts and media stay intact by default. You can opt to delete synced content on uninstall under **Advanced**.

## Contributing

Bug reports, ideas, and pull requests are always welcome. If a translation reads awkwardly, or your language isn't listed yet, check [languages/README.md](languages/README.md). For local setup, hooks, and tests, see the [Developer Guide](docs/DEVELOPER_GUIDE.md). Please report security issues privately via [SECURITY.md](SECURITY.md).

If Foldship saves you time, a star helps more people find it.

[![Star history](https://api.star-history.com/svg?repos=Frank-Loong/Foldship&type=Date)](https://www.star-history.com/#Frank-Loong/Foldship&Date)

## Credits

Inspired by [NotionNext](https://github.com/tangly1024/NotionNext), [Elog](https://github.com/LetTTGACO/elog), and [notion-content](https://github.com/pchang78/notion-content). Formulas, diagrams, and code highlighting are powered by [KaTeX](https://katex.org), [Mermaid](https://mermaid.js.org), and [Prism](https://prismjs.com).

<sub>[GPL-3.0](LICENSE) © Frank-Loong. Foldship is an independent open-source project and is not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation. Notion and WordPress are trademarks of their respective owners.</sub>
