=== Notion-to-WordPress ===
Contributors: Frank-Loong
Donate link: https://github.com/Frank-Loong/Notion-to-WordPress
Tags: notion, sync, import, webhook, math
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.0.0-beta.4
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Write in Notion, publish with WordPress. Databases, subpages, images and formulas stay in sync automatically.

== Description ==
Notion-to-WordPress publishes the pages of your Notion databases as WordPress
posts and keeps them up to date. Notion is the source of the content: a sync
replaces the text and the mapped fields of a post, and leaves everything else
alone.

**This is a beta release.** Please read "Known limitations" first.

*Keeping in sync*

* Every 10 minutes by default, on demand, or right after a change through a Notion webhook
* Only changed pages are imported; edits made while a sync runs or fails are picked up by the next one
* A sync works in short steps, continues in the background and survives timeouts
* Rate limits and temporary errors of Notion are retried

*Content*

* Text, lists, tables, toggles, callouts, columns, code, bookmarks and embeds, nested to any depth and without a length limit
* Formulas and chemistry (KaTeX, mhchem) and Mermaid diagrams, loaded from your own site and only where needed
* Inline databases as table, gallery, list or board, with the filter and order of the Notion view
* Subpages as pages of their own, with their hierarchy; links between synced pages lead to your site
* Images and files are stored in the media library once
* Stored as HTML or as block editor blocks

*Safety*

* A post is removed only when Notion confirms that the page is in its trash. Failed requests and revoked access never remove anything
* Removed posts go to the WordPress trash or become drafts, and return when the page is restored
* Webhook notifications are checked by secret address and signature

== Installation ==
1. Upload the ZIP under **Plugins → Add New → Upload Plugin** and activate it.
2. Create an internal integration at https://www.notion.so/profile/integrations and copy its secret.
3. In Notion, open the database, choose **··· → Connections** and add the integration.
4. In WordPress, open **Notion to WordPress → Connection & sync**, paste the secret and the link to the database, and choose **Test connection**.
5. Save, then start a **Smart sync** in the overview.

The complete guide is on GitHub, in English and Chinese:
https://github.com/Frank-Loong/Notion-to-WordPress/blob/main/docs/Wiki.md

== Frequently Asked Questions ==
= Why does a page not appear? =
Only pages whose status is "Published", "Public", "Live" or a Chinese
equivalent become public. All others are saved as drafts. Pages that failed are
listed in the overview together with the reason.

= What happens to edits I make in WordPress? =
The next update from Notion replaces the text and all mapped fields. Authors,
comments, and fields without a mapping are kept.

= Can a network problem delete my posts? =
No. A post is only moved to the trash (or changed to a draft) when Notion
explicitly reports its page as trashed. The custom field
`_notion_protect_from_deletion` with the value `yes` protects a post even then.

= Does the plugin send data to other services? =
It reads from the Notion API and downloads the files your pages use. Link cards
read the title and image of the linked website. Formulas and
diagrams are loaded from your own site unless you choose a CDN.

= What happens on uninstall? =
Settings and logs are removed. Synced posts and files stay unless you ask for
their removal under **Advanced & logs**.

== Known limitations ==
* The automated tests run against a simulated Notion API. A sync with a real Notion account should be tried on a staging site first.
* Notion does not report changes of subpages with their database, so the scheduled sync checks them individually, up to 100 per run. A webhook updates them right away.
* Multisite: each site has its own settings. Activating the plugin for a whole network is not covered by the tests.
* Timeline, calendar, chart, form and map views are shown as a table.

== Changelog ==
= 2.0.0-beta.4 =
* The first sync after the update imports every page once more, to repair content that earlier versions stored incompletely.
* Content: complete pages of any length, deeply nested blocks, toggle headings, tables of contents, links between pages, backslashes in formulas, and all property types in inline databases.
* Sync: retries, resumable steps, no overlapping syncs, correct handling of time zones and of edits made during a sync, databases with several data sources.
* Fields: password, emptied tags and categories, and custom fields follow Notion. Authors are no longer overwritten.
* Removal: a webhook moves posts to the trash instead of deleting them permanently.
* Settings: new settings page. Options that never had an effect were removed. The API key is no longer shown.
* Front end: nothing is loaded on pages without Notion content. Dark mode and theme colors are respected.
* Requires WordPress 6.0.

= 2.0.0-beta.3 and earlier =
See the commit history:
https://github.com/Frank-Loong/Notion-to-WordPress/commits

== Chinese Readme (中文说明) ==
完整中文文档请参阅仓库中的 [README-zh_CN.md](https://github.com/Frank-Loong/Notion-to-WordPress/blob/main/README-zh_CN.md)
