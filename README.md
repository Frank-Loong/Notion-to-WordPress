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

Foldship is a free, open-source WordPress plugin. It turns the pages of a Notion database into posts, and a page with its subpages into a manual or knowledge base. When you change something in Notion, your site follows. There is nothing to copy, and no other service in between.

## Up and running in two steps

Paste the key of your integration, then pick a database or page from the list. You can leave everything else as it is.

<img src="images/demo-setup.webp" alt="Recording: paste a key and a link, and ten pages are published" width="100%">

## Databases look like they do in Notion

Tables, boards, galleries, lists, calendars, timelines, charts, maps, forms and dashboards keep your filters, groups and colors. Turn on **Show all views** to let visitors switch between them.

<img src="images/demo-views.webp" alt="Recording: a database as table, board, calendar, timeline, chart and dashboard" width="100%">

## So does everything else on the page

Columns, toggles, callouts, tabs, synced blocks, to-dos, highlighted code, KaTeX formulas, chemistry, Mermaid diagrams, embeds and PDFs all come along, nested as deep as you like. Subpages get a page of their own. Links between pages, even to a single block, work on your site, too.

<img src="images/published-page.webp" alt="A published page with a callout, columns, a formula, code and a diagram" width="100%">

## Safe to leave running

- **Quick.** Only changed pages are read: every 10 minutes, when you press the button, or right away through a webhook.
- **Patient.** After a timeout, a rate limit or a crash, a sync continues where it stopped. If a page can't be read completely, your post stays as it was.
- **Careful with deletions.** A post goes to the trash only when Notion confirms that its page is there. Restore the page, and the post returns.
- **Images don't disappear.** Notion's file links expire, so uploaded files are stored in your media library. Images from other websites load from where they are.
- **You decide what goes live.** Use your own status names, have an editor approve pages first, or leave drafts in Notion. If syncing ever stops, you get an email.
- **No baggage.** No account, no tracking, no extra database tables. Scripts load only on pages that need them.

Slugs, dates, authors, categories, tags, featured images and passwords come from Notion properties, and checkboxes pin a post or close its comments. So do custom fields, Advanced Custom Fields, custom taxonomies, and the SEO data of Yoast SEO, All in One SEO, Rank Math, SEOPress and The SEO Framework. With Polylang or WPML, translations are connected, too.

The settings speak 24 languages.

## Install

You need WordPress 6.0 and PHP 8.0 or later.

1. Download `foldship-<version>.zip` from [Releases](https://github.com/Frank-Loong/Foldship/releases/latest), and upload it under **Plugins → Add New → Upload Plugin**.
2. Create an [internal integration](https://www.notion.so/profile/integrations) in Notion, and add it to your database or page under **··· → Connections**.
3. Open **Foldship** in WordPress, paste the key, choose what to publish, and press **Connect and sync**.

New versions appear under **Dashboard → Updates**. The [user guide](docs/Wiki.md) covers database templates, field names, the webhook and troubleshooting.

> [!TIP]
> If your site already has content, try your database on a staging site first.

## Questions

**Does it change anything in Notion?** No, permission to read is enough. There is one exception, and it is off by default: the plugin can write the address of each post back to its page.

**What happens to edits in WordPress?** Notion wins: the next change there replaces the text and the mapped fields. Comments and everything else stay.

**Which editor and theme?** Any. Pages are stored as plain HTML or as blocks of the block editor, and follow the fonts and colors of your theme, light or dark.

**What if I remove the plugin?** Your posts and images stay.

## Contributing

Bug reports, ideas and pull requests are welcome. So are translations: if something sounds odd in your language, or your language is missing, [here is how to fix it](languages/README.md). The [developer guide](docs/DEVELOPER_GUIDE.md) covers the setup, the hooks and the tests. Please report [security problems](SECURITY.md) privately.

If Foldship is useful to you, a star helps others find it.

[![Star history](https://api.star-history.com/svg?repos=Frank-Loong/Foldship&type=Date)](https://www.star-history.com/#Frank-Loong/Foldship&Date)

## Thanks

To [NotionNext](https://github.com/tangly1024/NotionNext), [Elog](https://github.com/LetTTGACO/elog) and [notion-content](https://github.com/pchang78/notion-content) for ideas, and to [KaTeX](https://katex.org), [Mermaid](https://mermaid.js.org) and [Prism](https://prismjs.com), which draw the formulas, diagrams and code.

<sub>[GPL-3.0](LICENSE) © Frank-Loong. Foldship is an independent project, not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation. Notion and WordPress are trademarks of their owners.</sub>
