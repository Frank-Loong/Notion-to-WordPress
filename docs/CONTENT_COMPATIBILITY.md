[Foldship](../README.md) · [User Guide](Wiki.md) · **Supported Content** · [Architecture](PROJECT_OVERVIEW.md) · [Developer Guide](DEVELOPER_GUIDE.md) · [中文](CONTENT_COMPATIBILITY-zh_CN.md)

# Supported Content

This reference documents how each Notion block and inline database view maps to WordPress. Content can be stored either as clean HTML or as native Gutenberg blocks: in block mode, paragraphs, headings, lists, quotes, images, and dividers become native core blocks while richer Notion structures use HTML blocks.

To see everything live at once, compare [the source page in Notion](https://frankloong.notion.site/4487544376be817d8c11e95cff526456) with [the same post in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint.json).

## Blocks

| Notion block | WordPress output | Notes |
| --- | --- | --- |
| Page cover | Featured image | Used automatically unless a mapped featured-image property overrides it |
| Paragraph, Headings 1–4, Quote, Divider | Matching semantic HTML / core blocks | Preserves text and background colors |
| Bulleted & numbered lists | Nested `<ul>` / `<ol>` | Preserves custom start numbers and list numbering formats |
| To-do list | Read-only checkboxes | Checked state preserved |
| Toggle & toggle heading | Native `<details>` / `<summary>` | Collapsible with zero JavaScript |
| Callout | Styled container with icon, color, and nested blocks | Supports emoji, Notion icons, and uploaded images |
| Code block | `<pre><code class="language-…">` | Syntax highlighting for ~50 languages via Prism, plus a copy button |
| Mermaid code block | Rendered SVG diagram | Adapts to light/dark themes; falls back to raw source on syntax errors |
| Block & inline equations | KaTeX (with `mhchem` for `\ce` / `\pu`) | Falls back to raw expression on syntax errors |
| Simple table | HTML `<table>` with header row/column | Preserves merged cells (`colspan` / `rowspan`) |
| Columns | Responsive CSS columns | Stacks vertically on narrow viewports |
| Table of contents | Heading anchor list | Links directly to page headings |
| Breadcrumb | Live ancestor trail | Resolves current parent page titles and URLs on render |
| Uploaded image | Media Library attachment (`srcset`) | Caption becomes alt text; SVG uploads are sanitized to strip scripts |
| External image | Hotlinked `<img>` (`no-referrer`, lazy-loaded) | Optional setting to mirror external images locally |
| Video, audio, file, PDF | Native player, download link, or viewer | Notion-hosted uploads are mirrored to the Media Library |
| Tabs | Interactive tabbed panels | Degrades cleanly to stacked sections without JS or when printing |
| Embedded HTML file | Sandboxed `<iframe srcdoc>` | Isolated from your site origin and cookies |
| Embed | oEmbed or allowed `<iframe>`, else link card | Honors WordPress core oEmbed providers and your iframe allowlist |
| Bookmark & link preview | Rich card (title, description, cover) | Bookmarks pointing to synced Notion pages convert into direct site links |
| Inline / linked database | All 10 Notion views | See [Inline databases](#inline-databases) below |
| Subpage (`child_page`) | Link to the synced WordPress page | Synced recursively as its own WordPress page, preserving hierarchy |
| Link to page / page mention | Internal WordPress link | Points to your site if synced, otherwise falls back to Notion |
| Block deep link (anchor) | Jumps directly to that block on your site | Automatically expands any enclosing toggles or tabs along the way |
| Synced block | Live synced content | Refreshed roughly once an hour (or immediately on manual sync) |
| Template, meeting notes, transcription | Titled static sections | Read-only output |
| Unsupported / future blocks | HTML comment naming the block type | Handled defensively so unknown blocks never abort an import |

## Inline databases

- **View fidelity**: Filters, quick filters, sorts, visible columns, and grouping come directly from your Notion view. Linked database views work identically to original inline databases. By default Foldship renders the first view; you can override the view or layout per database under **Content**.
- **Card covers**: Gallery and board cards display either the page cover or the first image from the property configured as the view's card preview.
- **Property types**: All Notion property types are rendered, including formulas, rollups, relations, people, files, unique IDs, places, and buttons (rendered empty).
- **Multi-view tabs**: Enable **Show all views** under **Content** to let visitors switch between up to 20 Notion views using tabs.
- **Views that cannot be read**: Notion’s API does not give out some views, such as the feed. They are left out, and the other views are shown as usual.
- **Search & paging**: Databases with 10+ rows include a client-side search box. Long lists show 50 rows initially (with a **Show more** button); printed pages include every row.
- **Row links**: Entries whose Notion pages are synced link straight to your WordPress site; unsynced rows link to Notion.
- **Refresh cadence**: Because Notion doesn't bump a host page's `last_edited_time` when an embedded database changes, pages with inline databases refresh automatically about once per hour, or immediately on a manual sync. Standalone databases embedded with `[foldship_database]` refresh after every completed sync.

| Notion view | On WordPress |
| --- | --- |
| Table | Sortable columns right in the browser, with optional collapsible groups |
| List & gallery | Groups, card cover sizes (`small` / `medium` / `large`), and image fit (`cover` / `contain`) |
| Board | Columns in Notion's exact order with native option colors |
| Calendar | Month-by-month switcher; switches to a compact date list on mobile screens |
| Timeline | Horizontal Gantt bars scaled automatically by days, weeks, months, or years |
| Chart | Column, bar, line, donut, and single-number charts rendered in pure HTML/SVG with an accessible data table |
| Map | OpenStreetMap tiles with numbered pins plus a place list |
| Dashboard | Multi-widget layouts rendered side by side |
| Form | Button linking visitors to submit the form in Notion |

## Notion API versions

Pages, blocks, and standard databases use `Notion-Version: 2022-06-28`, while database views and multi-source databases use `2026-03-11`. Null person names introduced in `2026-12-01` fall back gracefully to `person.email`, and unrecognized block types never interrupt a page sync.

## Test coverage

- `tests/unit/ContentConverterSnapshotTest.php` — full HTML & Gutenberg snapshots for `tests/fixtures/notion/core-content-blocks.json`
- `tests/unit/CurrentContentCompatibilityTest.php` — newer Notion blocks (tabs, headings 4, meeting notes, templates, etc.)
- `tests/e2e/scenarios/40-rendering.php`, `60-media.php`, `70-wordpress.php` — real WordPress post storage and rendering checks
- `tests/e2e/browser.js` — Playwright visual, responsive, light/dark theme, accessibility (axe-core), and Gutenberg editor checks
