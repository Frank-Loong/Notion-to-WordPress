**🏠 Home** • [📚 User Guide](docs/Wiki.md) • [📊 Project Overview](docs/PROJECT_OVERVIEW.md) • [🚀 Developer Guide](docs/DEVELOPER_GUIDE.md) • [🔄 Changelog](https://github.com/Frank-Loong/Notion-to-WordPress/commits)

**🌐 Language:** **English** • [中文](README-zh_CN.md)

---

# <img src="images/icon.svg" width="80" height="80" align="center"> Notion-to-WordPress

Write in Notion, publish with WordPress. Databases, subpages, images and formulas stay in sync automatically.

![GitHub Stars](https://img.shields.io/github/stars/Frank-Loong/Notion-to-WordPress?style=social) ![Release](https://img.shields.io/github/v/tag/Frank-Loong/Notion-to-WordPress) ![License](https://img.shields.io/github/license/frank-loong/notion-to-wordpress)

## Overview

**Notion-to-WordPress** is a WordPress plugin that publishes the pages of your Notion databases as WordPress posts and keeps them up to date. You write and organize in Notion, and the website follows. No copying and pasting.

<p align="center">
  <img src="images/settings-overview.png" alt="Overview of the plugin" width="90%"><br/>
  <em>Start a sync with one button, or leave it to the schedule</em>
</p>

<p align="center">
  <img src="images/published-page.webp" alt="A published page" width="90%"><br/>
  <em>The result in WordPress: callouts, to-dos, code, formulas, chemistry, diagrams, and gallery and board views</em>
</p>

<details>
<summary>Recordings: a page in Notion, and the synced WordPress post</summary>
<p align="center"><img src="images/demo-notion-page.gif" alt="Notion page" width="90%"></p>
<p align="center"><img src="images/demo-wordpress-post.gif" alt="WordPress post" width="90%"></p>
</details>

## Features

**Stays in sync**
- Every 10 minutes by default, on demand, or shortly after a change through a webhook
- Only processes changed pages. Edits made during a sync or an outage are not lost; the next sync picks them up
- Works in short steps in the background and continues after a timeout or crash. Copes with rate limits and temporary errors of Notion

**Complete content**
- Lists, tables, toggles, callouts, columns, embeds and more, at any length and depth
- Code with syntax highlighting for about 50 languages, and a button to copy it
- KaTeX formulas, mhchem chemistry and Mermaid diagrams, loaded from your own site and only on pages that need them
- Inline databases as table, gallery, list or board, with the filter and order of the Notion view
- Subpages are published with their hierarchy, and links between synced pages lead to your site
- Images and files are stored in the media library, once each
- Stored as HTML, or as blocks that the block editor can edit

**Never deletes by mistake**
- A post is moved to the WordPress trash only when Notion explicitly reports that its page is in the trash. Network errors and revoked access do not affect it
- Restore the page in Notion, and the post returns

**Fits your site**
- Maps title, address, status, date, author, excerpt, categories, tags, featured image and password
- Fills custom fields, Advanced Custom Fields and custom taxonomies, and the title, description and keyword of Yoast SEO, Rank Math, SEOPress and The SEO Framework
- Several databases, each with its own post type

**Pleasant to use**
- A calm settings app for desktop and phone, light and dark, in English and Chinese. Properties are matched while you type, and mistakes are explained where they happen
- Update single posts from the post list, preview a sync with WP-CLI, and see problems in Site Health
- New versions appear under **Dashboard → Updates** and install with one click

See [Content compatibility](docs/CONTENT_COMPATIBILITY.md) for every kind of block.

## Quick start

Requires WordPress 6.0 and PHP 8.0 or later.

1. **Install**: download the ZIP from [Releases](https://github.com/Frank-Loong/Notion-to-WordPress/releases), then upload and activate it in WordPress
2. **Connect**: create an integration in Notion, add it to your database, and paste its key and the link to the database in WordPress
3. **Sync**: choose "Sync now"

The [📚 User Guide](docs/Wiki.md) has step-by-step instructions, database templates, the webhook setup and troubleshooting.

> **Before the first sync on a live site**, sync your own database to a staging site once, and keep backups. The automated tests run on real WordPress and MySQL, but against a simulated Notion API.

## Contributing ⭐
If this project helps you, please smash that **Star**! PRs, issues, translations and ideas are warmly welcome.

* [Contributing](CONTRIBUTING.md) and the [🚀 Developer Guide](./docs/DEVELOPER_GUIDE.md)
* [Open an Issue](https://github.com/Frank-Loong/Notion-to-WordPress/issues)
* [Feature Requests](https://github.com/Frank-Loong/Notion-to-WordPress/discussions)
* [Report a vulnerability](SECURITY.md)

## Acknowledgments

This project was inspired by and references the following excellent open-source projects:

- **[NotionNext](https://github.com/tangly1024/NotionNext)** - A powerful static blog system based on Notion, providing valuable insights for Notion API integration and content processing
- **[Elog](https://github.com/LetTTGACO/elog)** - An open-source blog writing client that supports multiple platforms, offering great reference for multi-platform content synchronization
- **[notion-content](https://github.com/pchang78/notion-content)** - Content management solutions that helped shape our approach to Notion content handling

We extend our heartfelt gratitude to these projects and their maintainers for their contributions to the open-source community, which made this project possible.

## 📄 License

This project is open-source under the [GPL-3.0](LICENSE) license.

## 🌟 Star History

[![Star History Chart](https://api.star-history.com/svg?repos=Frank-Loong/Notion-to-WordPress&type=Date)](https://www.star-history.com/#Frank-Loong/Notion-to-WordPress&Date)

---

<div align="center">

**[⬆️ Back to Top](#overview) • [📚 User Guide](docs/Wiki.md) • [📊 Project Overview](docs/PROJECT_OVERVIEW.md) • [🚀 Developer Guide](docs/DEVELOPER_GUIDE.md) • [🔄 Changelog](https://github.com/Frank-Loong/Notion-to-WordPress/commits)**

© 2025–2026 Frank-Loong · GPL-3.0

</div>
