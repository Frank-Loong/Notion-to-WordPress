=== Foldship ===
Contributors: Frank-Loong
Tags: notion, sync, import, webhook, math
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.7.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Write in Notion, publish on WordPress. Pages, databases, images and formulas come along, and your site stays up to date.

== Description ==
Foldship turns the pages of a Notion database into WordPress posts and keeps them up to date. It can also publish a single page with all of its subpages. Paste a key, choose what to publish, and keep writing in Notion.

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
* Title, description and keyword of Yoast SEO, All in One SEO, Rank Math, SEOPress and The SEO Framework
* Languages and translations for Polylang and WPML
* Several databases and pages, each with its own post type
* All pages of a database, or only those with a value you choose, so several sites can share one

*Control*

* Decide which status publishes a page or sends it to review, and whether unfinished pages become drafts or stay in Notion
* Preview what a sync would do
* Open or update the Notion page of a post from the toolbar of your site, the post list or the editor
* Former addresses of pages lead to the new ones
* Keep single posts even when their page is deleted
* Take over posts that already exist, by their slug
* Publish with a button in Notion
* If you want, the address of each post is written back to its Notion page
* Keep the key in wp-config.php
* Settings in 24 languages, including those written from right to left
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

= Does the plugin change anything in Notion? =
Not unless you ask it to. If you choose a property under **Fields → Address in
Notion**, it writes the address of each post there, and nothing else.

= Can a network problem delete my posts? =
No. A post is only moved to the trash (or changed to a draft) when Notion
explicitly reports its page as trashed. An option in the editor protects a post
even then.

= Which other services does the plugin use? =
* **Notion** (https://www.notion.so), the source of your content. The plugin sends your integration secret and the IDs of the pages and databases to read to api.notion.com, and downloads the files your pages use. If you choose so, it also writes the addresses of your posts to your pages. See the terms (https://notion.notion.site/Terms-and-Privacy-28ffdd083dc3473e9c2da6ec011b58ac) and the privacy policy (https://www.notion.com/trust/privacy-policy) of Notion.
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
= 2.7.0 =
* New: publish only some pages of a database, chosen by any property. This way, several sites can share one database.
* New: **Preview** in the overview lists what a sync would do, before anything changes.
* New: when the slug or the parent of a page changes, its former address and those of its subpages lead to the new ones.
* **Check for updates** asks GitHub directly. Before, it failed on servers that cannot reach WordPress.org quickly, and when GitHub limits the requests of a server. If another plugin has switched updates off, it leads to the release on GitHub. If it does fail, the message names the reason.

= 2.6.1 =
* The language chosen under **Advanced** works on every site. Before, the settings appeared in English as soon as another plugin loaded its own translation.
* Choosing a language for this plugin no longer affects the language of other plugins.

= 2.6.0 =
* New: a Notion page can be published without a database, together with all of its subpages in the same hierarchy.
* New: after you paste the key, the databases and pages it can read are listed. Choose one with a click instead of looking for its link.
* New: the settings are available in 24 languages, among them Arabic, Persian, Hebrew and Urdu, which are written from right to left.
* New: with Polylang or WPML, a page gets its language from a property in Notion, and a relation connects it with its translations.
* New: the address of a post can be written back to its Notion page. This is off until you choose a property for it under **Fields**.
* New: checkboxes in Notion keep a post at the top of the blog, and allow comments or close them.
* New: a category such as "Recipes > Cakes" is stored as "Cakes" in "Recipes".
* New: title, description and keyword are also saved to All in One SEO.
* New: posts that already exist can be taken over by their slug. Their former text stays in the revisions.
* New: the status "Pending" or "Pending Review" sends a page to review in WordPress.
* New: a button or automation in Notion can update a page, with the action "Send webhook" and the address of the webhook.
* New: the key can be in `wp-config.php`, as `FOLDSHIP_API_KEY`.
* New: **Help → Check for updates** asks GitHub right away.
* If you change the type of a page in Notion, for example from Post to Page, its post changes as well. Before, only new posts got the type.
* Groups in a person property no longer prevent the author from being found.
* If you set up the webhook before version 2.2, compare its address in Notion with the one under **Sync**, and replace it if they differ.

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
* Formulas and rollups that Notion cannot calculate, because they depend on too many pages, no longer count as empty. The post keeps its status, date and other fields.
* Charts with a gap in their data are drawn again. If one is missing in a post, choose **Update from Notion** in the list of posts.
* Diagrams on dark pages: pie charts, mind maps, timelines, branches and Sankey diagrams have colors that can be seen, and text stays readable on boxes with a color of their own.

= 2.2.0 =
* The plugin can be translated into any language. Chinese is included.
* Sites can switch between the edition from GitHub and the one from WordPress.org, and keep all settings and posts.
* For developers: hooks begin with `foldship_`.

Earlier versions: https://github.com/Frank-Loong/Foldship/releases

== Upgrade Notice ==
= 2.7.0 =
Publish only some pages of a database, preview a sync, and keep old addresses of pages working. Checking for updates works on more servers.

= 2.6.1 =
Fixes the choice of language in the settings.

= 2.6.0 =
Publish pages with their subpages, choose databases from a list, connect translations with Polylang or WPML, and use the settings in 24 languages.

= 2.3.1 =
Links to blocks work with every theme, and dates follow the format of your site. The first sync after the update imports every page once more.

= 2.3.0 =
Choose which status publishes a page, leave unfinished pages in Notion, and open Notion from any post. Faster on large sites.

== Chinese Readme (中文说明) ==
完整中文文档请参阅仓库中的 [README-zh_CN.md](https://github.com/Frank-Loong/Foldship/blob/main/README-zh_CN.md)
