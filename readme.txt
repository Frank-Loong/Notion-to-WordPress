=== Foldship ===
Contributors: Frank-Loong
Tags: notion, sync, import, webhook, math
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.4.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Write in Notion, publish on WordPress. Pages, databases, images and formulas arrive complete and stay up to date.

== Description ==
Foldship turns the pages of a Notion database into WordPress posts and keeps them up to date. It can also publish a single page with all of its subpages. Paste a key, choose what to publish, and your site follows what you write. It was called Notion-to-WordPress before.

*Keeping in sync*

* Every 10 minutes, on demand, or right after a change through a Notion webhook
* Only changed pages are imported; edits made while a sync runs or fails are picked up by the next one
* A sync works in short steps, continues in the background and survives timeouts, rate limits and crashes

*Content*

* Text, lists, tables, toggles, callouts, columns, tabs, bookmarks and embeds, nested to any depth and without a length limit
* Code with syntax highlighting for about 50 languages, and a button to copy it
* Formulas and chemistry (KaTeX, mhchem) and Mermaid diagrams, loaded from your own site and only where needed
* Inline databases as table, board, gallery, list, calendar, timeline, chart, map, form or dashboard, with the filter, order, groups and colors of the Notion view, and tabs to switch between views
* Subpages as pages of their own, with their hierarchy; links between synced pages, and to single blocks, lead to your site
* Images and files uploaded to Notion are stored in the media library, because their links expire; images from other websites load from their own address
* Stored as HTML, or as blocks that the block editor can edit

*Fields*

* Title, slug, status, date, author, excerpt, categories, tags, featured image, password
* Custom fields, Advanced Custom Fields, custom taxonomies and custom post types
* Title, description and keyword of Yoast SEO, Rank Math, SEOPress and The SEO Framework
* Several databases and pages, each with its own post type

*Control*

* Decide which status publishes a page or sends it to review, and whether unfinished pages become drafts or stay in Notion
* Open or update the Notion page of a post from the toolbar of your site, the post list or the editor
* Keep single posts even when their page is deleted
* Take over posts that already exist, by their slug
* Publish with a button in Notion
* Keep the key in wp-config.php
* WP-CLI: `wp notion sync`, with `--dry-run` to see what would happen, `wp notion update` and `wp notion status`
* Site Health tells you when the connection or the schedule has a problem, and an email when syncing stops working

*Safety*

* A post is removed only when Notion confirms that the page is in its trash. Failed requests and revoked access never remove anything
* Removed posts go to the WordPress trash or become drafts, and return when the page is restored
* Webhook notifications are checked by secret address and signature. Notion does not sign those of buttons, so only the page ID is used from them

Foldship is an independent project, not affiliated with or endorsed by Notion Labs, Inc. or the WordPress Foundation.

== Installation ==
1. Install the plugin under **Plugins → Add New**, or upload its ZIP there, and activate it.
2. Create an internal integration at https://www.notion.so/profile/integrations and copy its secret.
3. In Notion, open the database or page, choose **··· → Connections** and add the integration.
4. In WordPress, open **Foldship**, paste the secret, choose what to publish, and press **Connect and sync**.

The complete guide is on GitHub, in English and Chinese:
https://github.com/Frank-Loong/Foldship/blob/main/docs/Wiki.md

== Frequently Asked Questions ==
= Why does a page not appear? =
Only pages whose status is "Published", "Public", "Live" or a Chinese
equivalent become public. All others are saved as drafts. You can choose other
values under **Fields**. Pages that failed are listed in the overview together
with the reason.

= What happens to edits I make in WordPress? =
The next update from Notion replaces the text and all mapped fields. Comments,
and fields that your database does not have, are kept.

= Can a network problem delete my posts? =
No. A post is only moved to the trash (or changed to a draft) when Notion
explicitly reports its page as trashed. An option in the editor protects a post
even then.

= Which other services does the plugin use? =
* **Notion** (https://www.notion.so), the source of your content. The plugin sends your integration secret and the IDs of the pages and databases to read to api.notion.com, and downloads the files your pages use. See the terms (https://notion.notion.site/Terms-and-Privacy-28ffdd083dc3473e9c2da6ec011b58ac) and the privacy policy (https://www.notion.com/trust/privacy-policy) of Notion.
* **Websites you link to**: for link cards, your server reads the title and image of the linked page. Images that a page uses from other websites are loaded from there by the browsers of your visitors, unless you choose to store them.
* **OpenStreetMap**, only for the map view of a database: the browsers of your visitors load the map from tile.openstreetmap.org. See the tile usage policy (https://operations.osmfoundation.org/policies/tiles/) and the privacy policy (https://osmfoundation.org/wiki/Privacy_Policy).
* **Embedded websites**: videos and other embeds in your pages are loaded by the browsers of your visitors from their providers, for example YouTube. This applies to websites that WordPress supports itself, and to those that you allow.
* **A CDN, only if you choose one**: the browsers of your visitors then load the scripts for formulas and diagrams from it, for example from jsDelivr (https://www.jsdelivr.com/terms/terms-of-use). By default they come from your own site.
* **GitHub** (https://github.com), where new versions are published. WordPress asks api.github.com for them twice a day, without the address of your site. See the privacy statement (https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement).

The plugin does not collect usage data.

= What happens on uninstall? =
Settings and logs are removed. Synced posts and files stay unless you ask for
their removal under **Advanced**.

= Where is the source code? =
Everything is on GitHub, with the tests and the steps to build it:
https://github.com/Frank-Loong/Foldship

The files in `assets/dist` are made from `src` with `npm ci && npm run build:assets`. The files in `assets/vendor` are unchanged copies of KaTeX (https://github.com/KaTeX/KaTeX) and Mermaid (https://github.com/mermaid-js/mermaid). Syntax highlighting uses Prism (https://github.com/PrismJS/prism).

== Screenshots ==
1. Paste a secret, and choose what to publish.
2. The overview shows what is published, and what a sync changed.
3. A database from Notion, with tabs for its views.
4. A page with a callout, columns, a formula, code and a diagram.
5. The webhook connects by itself.

== Known limitations ==
* Notion does not report changes of subpages by itself, so the scheduled sync checks them individually, up to 100 per run. A webhook updates them right away.
* Multisite: each site has its own settings. There are no settings for the whole network.
* Forms are filled in on the website of Notion.

== Changelog ==
= 2.4.0 =
* New: a Notion page can be published without a database, together with all of its subpages in the same hierarchy.
* New: after you paste the key, the databases and pages it can read are listed. Choose one with a click instead of looking for its link. If nothing is shared with the key yet, the settings say so.
* New: posts that already exist can be taken over. With **Take over posts with the same slug** under **Fields**, a new page updates the post that has its slug instead of creating a second one. The former text stays in the revisions.
* New: the status "Pending" or "Pending Review" sends a page to review in WordPress.
* New: a button or automation in Notion can update a page, with the action "Send webhook" and the address of the webhook.
* New: the key can be in `wp-config.php`, as `FOLDSHIP_API_KEY`.
* Groups in a person property no longer prevent the author from being found.

= 2.3.1 =
* Links to a block in Notion always lead to that block on your site: also when the theme gives headings its own IDs for a table of contents, for list items in the block editor before WordPress 6.7, and when the link names only the block.
* A bookmark of one of your own Notion pages becomes a link to its post.
* Dates in the text appear in the date format of your site, for example "May 1, 2026 10:30 am" instead of "2026-05-01T10:30:00.000+08:00".
* **Show all views** covers up to 20 views of a database instead of 10, and an empty dashboard says so.
* The first sync after the update imports every page once more.

= 2.3.0 =
* New: choose which values of the status property publish a page or make it private, for example "Done". The settings show which of them exist in your database. A checkbox works as status, too.
* New: pages that are not finished can stay in Notion instead of becoming drafts. See **All other pages** under **Fields**.
* New: when you look at a post on your site, the toolbar has **Edit in Notion** and **Update from Notion**.
* New: one email when Notion could not be read for a day, for example because the key was removed. It can be turned off under **Sync**.
* Syncs need a third fewer database queries. On a site with 10,000 posts, saving 300 new pages takes about half as long, not counting the time Notion needs to answer.
* Posts without a Notion database load half as many styles.

= 2.2.1 =
* The project has a new address: https://github.com/Frank-Loong/Foldship. Version 2.1 and older no longer find updates by themselves. Upload `notion-to-wordpress-2.2.1.zip` once under **Plugins > Add New > Upload Plugin**.
* Formulas and rollups that Notion cannot calculate, because they depend on too many pages, no longer count as empty. The post keeps its status, date and other fields.
* Charts with a gap in their data are drawn again. If one is missing in a post, choose **Update from Notion** in the list of posts.
* Diagrams on dark pages: pie charts, mind maps, timelines, branches and Sankey diagrams have colors that can be seen, and text stays readable on boxes with a color of their own.

= 2.2.0 =
* The name Foldship is used everywhere now: folder, files, settings, hooks and addresses. Settings, posts and logs of existing sites are taken over by the update.
* The webhook has a new address. The former one keeps working, so nothing has to be changed in Notion.
* For developers: hooks begin with `foldship_`. The former names still work, with a deprecation notice.
* Ready for the plugin directory of WordPress.org. Sites can switch between that edition and the one from GitHub and keep all settings and posts.
* The texts in the code are English now, so the plugin can be translated into any language. Chinese is included as before.
* Messages in the log are in English.

= 2.1.0 =
* New name and icon: Notion-to-WordPress is now Foldship. Settings, addresses and updates stay the same.
* Databases: calendar, timeline, chart, map, form and dashboard join table, board, gallery and list, with the groups, sums and colors of Notion. Visitors can switch between all views with tabs, if you choose so under **Content**.
* Webhook: the switch works at once, without saving. The verification token appears by itself, and the settings say why a notification was refused.
* Images from other websites load from their own address instead of being copied to the media library. To store them as before, switch on **Store images from other websites, too**. Files uploaded to Notion are always stored, and copies made by earlier versions stay in the media library.
* Content: tabs, merged table cells and HTML files in embeds. Callouts have the color they have in Notion. Numbered formulas no longer overlap on phones.
* The first sync after the update imports every page once more, so that existing posts profit from these changes, too.

= 2.0.1 =
* The settings and published pages no longer lose their design after an update. Their styles and small scripts are now part of the page, because the caches of some browsers, servers and CDNs kept answering with the files of an earlier version.
* Advanced Custom Fields: a backslash in a text, such as `C:\new`, is kept.

= 2.0.0 =
* The first sync after the update imports every page once more, so that existing posts profit from these changes, too.
* Code: syntax highlighting for about 50 languages, readable on light and dark themes, and a button to copy it. Only loaded on pages with code.
* Embeds: websites that WordPress supports, such as X, Spotify, SoundCloud and Reddit, are embedded without an entry in the settings.
* Block editor format: texts, lists, quotes, images and dividers are now exactly what the editor saves itself, so it no longer reports invalid blocks.
* Titles and excerpts with "<" are complete.
* Automatic excerpts begin with the text of the page, not with its table of contents or the source of formulas and diagrams.
* Posts show the date of the last edit in Notion as their modification date, not the date of the sync.
* An address on a line of its own in a code block stays code.
* Lists of posts no longer load the scripts for formulas and diagrams when they only show excerpts.

= 2.0.0-beta.6 =
* Security: Mermaid and KaTeX were updated, because their previous versions had published vulnerabilities. Link previews no longer reach link-local addresses of your server.
* Updates: new versions appear under **Dashboard > Updates**, like those of other plugins. This works from this version on, so please install it once by hand.
* Featured images: the cover of a page is used when it has no featured image. An image chosen in WordPress stays.
* Content: SVG images are stored on your site after scripts are removed. Native Notion icons, titles of mentioned websites, places, and the card preview of a gallery or board are shown.
* Inline databases: quick filters of a view no longer make Notion refuse the request.
* Webhook: events are recognized, no matter whether Notion calls an inline database a database or a block.
* Speed: Mermaid is only loaded when a diagram comes into view. If a CDN does not answer, the files on your site are used.
* Accessibility: the published page and the settings are checked automatically against WCAG 2.2 AA, and work with the high-contrast colors of Windows.
* Tested with PHP 8.5, WordPress 7.2 and networks of sites.

= 2.0.0-beta.5 =
* New settings app: a sidebar with clear panes, light and dark, for desktop and phone. A new site only asks for a key and a database. Properties of your database are matched while you type, and mistakes are explained where they happen.
* Fields: slug, author, custom taxonomies, files, Advanced Custom Fields, and SEO data for Yoast SEO, Rank Math, SEOPress and The SEO Framework. On existing sites, slug, author and SEO stay off until you enter a property.
* Databases: each one can have its own post type, and a status for pages without a status property.
* Single posts can be updated from the post list, and kept when their page is deleted.
* WP-CLI commands with a dry run, a history of syncs, a test in Site Health, and hooks for developers.
* Speed: connections to Notion are reused. A first sync with 300 pages takes less than a third of the time in our benchmark.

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
https://github.com/Frank-Loong/Foldship/commits

== Upgrade Notice ==
= 2.4.0 =
Publish a page with its subpages, choose databases from a list, take over posts that already exist, and send pages to review.

= 2.3.1 =
Links to blocks work with every theme, and dates follow the format of your site. The first sync after the update imports every page once more.

= 2.3.0 =
Choose which status publishes a page, leave unfinished pages in Notion, and open Notion from any post. Faster on large sites.

= 2.2.1 =
Repairs charts with gaps and posts whose status comes from a large formula, and makes diagrams readable on dark pages.

= 2.2.0 =
The plugin uses its new name everywhere. Settings, posts and the webhook keep working.

= 2.1.0 =
All database views of Notion, an easier webhook, and a new name: Foldship. The first sync after the update imports every page once more.

= 2.0.1 =
Repairs settings that look broken after an update because a cache kept the files of an earlier version.

= 2.0.0 =
First stable version. The first sync after the update imports every page once more.

== Chinese Readme (中文说明) ==
完整中文文档请参阅仓库中的 [README-zh_CN.md](https://github.com/Frank-Loong/Foldship/blob/main/README-zh_CN.md)
