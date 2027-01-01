<div align="center">

<img src="assets/icon.svg" width="96" height="96" alt="">

# Foldship

**Write in Notion. Publish on WordPress.**

[![Release](https://img.shields.io/github/v/release/Frank-Loong/Foldship?color=ea3f2b)](https://github.com/Frank-Loong/Foldship/releases)
[![Checks](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml/badge.svg)](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/Frank-Loong/Foldship)](LICENSE)

[Download](https://github.com/Frank-Loong/Foldship/releases/latest) · [User guide](docs/Wiki.md) · [What is supported](docs/CONTENT_COMPATIBILITY.md) · [Changelog](https://github.com/Frank-Loong/Foldship/releases) · [中文](README-zh_CN.md)

<img src="images/hero.webp" alt="A post that was written in Notion, and the settings of the plugin" width="100%">

</div>

Foldship is a free, open-source plugin that syncs Notion to WordPress: the pages of a Notion database become posts and stay up to date, and a page with its subpages becomes a manual or knowledge base. Edit in Notion, and your site follows. No copying, no second editor, no service in between.

## Two steps to start

Paste the key of your integration, and choose a database or page from the list. The rest has sensible defaults.

<img src="images/demo-setup.webp" alt="Recording: paste a key and a link, and ten pages are published" width="100%">

## Your databases, view by view

Tables, boards, galleries, lists, calendars, timelines, charts, maps, forms and dashboards look the way you arranged them, with your filters, groups and colors. Turn on **Show all views**, and visitors can switch between them as in Notion.

<img src="images/demo-views.webp" alt="Recording: a database as table, board, calendar, timeline, chart and dashboard" width="100%">

## Everything on the page

Columns, toggles, callouts, tabs, synced blocks, to-dos, code with highlighting, KaTeX formulas, chemistry, Mermaid diagrams, embeds, PDFs and more, nested as deep as you like. Subpages become pages of their own, and links between them, even to a single block, keep working on your site.

<img src="images/published-page.webp" alt="A published page with a callout, columns, a formula, code and a diagram" width="100%">

## What you can rely on

- **Fast updates.** Only changed pages are read, every 10 minutes, on demand, or right away through a webhook.
- **No lost work.** Syncs run in short steps and resume after timeouts, rate limits and crashes. A page that can't be read completely is never saved half.
- **No accidental deletions.** A post goes to the trash only when Notion confirms that its page is there. Restore the page, and the post returns.
- **Images that last.** Files uploaded to Notion are stored in your media library, because their links expire. Images from other websites load from where they are.
- **You decide what goes live.** Use your own statuses, let an editor approve pages first, and leave unfinished ones in Notion. If syncing ever stops, you get an email.
- **Your site stays yours.** No account, no tracking, no extra tables in the database. Scripts load only on pages that need them.

It fills titles, slugs, dates, authors, categories, tags, featured images and passwords, as well as custom fields, Advanced Custom Fields, custom taxonomies, and the SEO data of Yoast SEO, Rank Math, SEOPress and The SEO Framework. You can connect several databases and pages, each with its own post type. Posts that already exist can be taken over by their slug.

## Install

You need WordPress 6.0 and PHP 8.0 or later.

1. Download `foldship-<version>.zip` from [Releases](https://github.com/Frank-Loong/Foldship/releases/latest), and upload it under **Plugins → Add New → Upload Plugin**.
2. Create an [internal integration](https://www.notion.so/profile/integrations) in Notion, and add it to your database or page under **··· → Connections**.
3. Open **Foldship** in WordPress, paste the key, choose what to publish, and press **Connect and sync**.

New versions appear under **Dashboard → Updates**. The [user guide](docs/Wiki.md) covers database templates, field names, the webhook and troubleshooting.

> [!TIP]
> If your site already has content, try your database on a staging site first.

## Questions

**Does it write to Notion?** No. It only needs permission to read.

**What about edits in WordPress?** Notion is the source: the next change there replaces the text and the mapped fields. Comments and everything else stay.

**Which editor and theme?** Any. Pages are stored as plain HTML or as blocks of the block editor, and follow the fonts and colors of your theme, light or dark.

**What if I remove the plugin?** Your posts and images stay.

## Contributing

Bug reports, ideas, translations and pull requests are welcome. The [developer guide](docs/DEVELOPER_GUIDE.md) explains the setup, the hooks and the tests, which run against real WordPress. Please report [security problems](SECURITY.md) privately.

If Foldship saves you time, a star helps others find it.

[![Star history](https://api.star-history.com/svg?repos=Frank-Loong/Foldship&type=Date)](https://www.star-history.com/#Frank-Loong/Foldship&Date)

## Thanks

To [NotionNext](https://github.com/tangly1024/NotionNext), [Elog](https://github.com/LetTTGACO/elog) and [notion-content](https://github.com/pchang78/notion-content) for ideas, and to [KaTeX](https://katex.org), [Mermaid](https://mermaid.js.org) and [Prism](https://prismjs.com), which draw the formulas, diagrams and code.

<sub>[GPL-3.0](LICENSE) © Frank-Loong. Foldship was called Notion-to-WordPress until version 2.0. It is an independent project, not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation. Notion and WordPress are trademarks of their owners.</sub>
