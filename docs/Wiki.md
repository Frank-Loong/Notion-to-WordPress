[Foldship](../README.md) · **User Guide** · [Supported Content](CONTENT_COMPATIBILITY.md) · [Architecture](PROJECT_OVERVIEW.md) · [Developer Guide](DEVELOPER_GUIDE.md) · [中文](Wiki.zh_CN.md)

# User Guide

- [Requirements](#requirements)
- [Getting started](#getting-started)
- [Sync modes & webhooks](#sync-modes--webhooks)
- [Field mapping](#field-mapping)
- [Publishing with an AI assistant](#publishing-with-an-ai-assistant)
- [Multilingual sites](#multilingual-sites)
- [Content rendering & knowledge bases](#content-rendering--knowledge-bases)
- [Deletions & recovery](#deletions--recovery)
- [Troubleshooting](#troubleshooting)
- [Advanced](#advanced)
- [Getting help](#getting-help)

## Requirements

| Requirement | Details |
| --- | --- |
| WordPress | 6.0 or later |
| PHP | 8.0 or later with `curl`, `mbstring`, and `json`; `dom` is recommended for bookmark link cards |
| Database | MySQL or MariaDB |
| Outbound network | Server can reach `api.notion.com` and Notion's file hosts (`*.amazonaws.com`, `*.notionusercontent.com`) |
| Notion permissions | Permission to create a connection and give it access to your database or page |

> [!TIP]
> If your WordPress site already has live content, test your first sync on a staging site before connecting production.

## Getting started

### 1. Prepare a Notion database (or root page)

You can connect any existing database or duplicate one of these ready-made templates:

- [English template](https://frankloong.notion.site/22a7544376be80799930fc75da738a5b?v=22a7544376be819793c8000cc2623ae3&source=copy_link)
- [Chinese template](https://frankloong.notion.site/22a7544376be808abbadc3d09fde153d?v=22a7544376be813dba3c000c778c0099&source=copy_link)
- [NotionNext English template](https://www.notion.so/tanghh/7c1d570661754c8fbc568e00a01fd70e?v=8c801924de3840b3814aea6f13c8484f&pvs=4) — uses the exact same property names, so [one database can power both sites](#sharing-a-database-with-notionnext)

The Foldship templates are a small blog about paper boats. One of its pages, *Every Notion block, on one page*, shows each kind of content Foldship can publish, down to all ten database views. The others show subpages, a password, drafts, and private posts.

<img src="../images/template.webp" alt="The Foldship template in Notion: one page per row, with type, status, summary, category, tags, password, and date" width="720">

Only a title property is required. If your database has no status property, synced pages default to drafts (configurable per source).

**No database needed for handbooks:** You can also pick a regular Notion page as a source. Foldship publishes it together with all of its nested subpages in the same hierarchy, which works well for documentation and knowledge bases. Standalone pages have no database properties, so Foldship uses their title and cover image.

### 2. Create a connection in Notion

1. Open [**Developer connections**](https://app.notion.com/developers/connections) in the workspace that holds your database, and click **New connection**. Give it a name, choose **API token** as the authentication method, and leave the token without an expiration date. If Notion shows no developer tools, turn them on in its settings under **Developer** first.
2. Under **Configuration**, **Read content** is the only capability required. To match WordPress authors by email, also enable **Read user information including email addresses**. Foldship never modifies Notion unless you opt in to [writing post URLs back to Notion](#writing-post-urls-back-to-notion).
3. Copy the **API token** from the same place. It starts with `ntn_`.

> [!IMPORTANT]
> By default, a token never expires. If you give it an expiration date or replace it in Notion, syncing stops until you paste the new token into Foldship. Your posts stay as they are.

### 3. Choose what the connection may read

Open **Content access** of the connection, click **Edit access**, and choose your databases and pages. Everything inside a page is included.

You can do the same from a page: open its **···** menu, then **Connections**, and add your connection.

<img src="../images/notion-connect.webp" alt="Demo: creating a connection, copying its API token, and choosing a database under Content access" width="600">

*Simplified drawing of steps 2 and 3. Notion itself looks a little different.*

### 4. Install Foldship

Download `foldship-<version>.zip` from [Releases](https://github.com/Frank-Loong/Foldship/releases). In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate it.

Or install via WP-CLI:

```bash
wp plugin install foldship-<version>.zip --activate
```

### 5. Connect and run your first sync

1. Open **Foldship** in WordPress and paste your API token. Every database and top-level page shared with that connection appears below; click one to select it. Newly shared items can take a few seconds to appear in Notion's search index. Click **Look again** or paste the Notion link directly if yours isn't listed yet.
2. Click **Connect and sync**. Any validation or connection errors appear inline right below the relevant field.

Once syncing starts, feel free to close the tab; it keeps running in the background. When it finishes, **Overview** shows counts of imported, updated, removed, and failed pages, along with the exact reason for any failures. Below that are the posts that changed last, each with a link to its page in Notion. If everything arrived as drafts, **Overview** tells you why and where to change it.

<img src="../images/settings-overview.png" alt="Foldship Overview screen" width="720">

<img src="../images/demo-setup.webp" alt="Demo: connecting a Notion database and running the initial sync" width="720">

You can connect additional databases and pages anytime under **Connection**. Unconnected items shared with your connection are listed there for one-click addition. Each source can define its own default post type and fallback status; field mappings are shared across databases.

<img src="../images/settings-connection.png" alt="Foldship Connection settings" width="720">

### Publishing only a subset of a database

Expand a database under **Connection** and add a condition to **Only some pages**. Examples:

| Property | Value | What gets published |
| --- | --- | --- |
| `Site` | `Blog` | Pages tagged with `Blog` (even if other options are selected too). Another WordPress site can share the exact same database with `Shop`. |
| `Category` | `News, Events` | Pages matching at least one of the listed values. |
| `Publish` | *(empty)* | For checkboxes: checked rows. For any other property type: rows where the property isn't empty. |

Unmatched pages stay in Notion and are never imported. If a previously published page stops matching the filter, its WordPress post switches to draft. If you rename or delete the filter property in Notion, syncing stops with a clear error message and leaves your existing posts untouched.

With several conditions, a page has to meet all of them, for example `Site` is `Blog` and `Archived` is not checked (choose **is not** and leave the value empty).

### When databases name their properties differently

The names under **Fields** apply to all databases. If one of them calls a property something else, expand it under **Connection**, open **Different property names**, and fill in just that name. Everything you leave empty keeps using **Fields**.

### Keeping the API token in `wp-config.php`

If you prefer not to store your Notion key in the WordPress database, define it in `wp-config.php`:

```php
define( 'FOLDSHIP_API_KEY', 'ntn_…' );
```

### Adopting existing WordPress posts

By default, every Notion page creates a new WordPress post. To connect Notion pages to posts that already exist on your site, enable **Take over posts with the same slug** under **Fields**, then enter each existing post's slug in Notion's slug property.

On the next sync, Foldship links and updates that post in place, preserving its URL, comments, and original content (saved automatically as a WordPress revision). Because Notion also controls post status, wait until the page is ready to go live before assigning a live post's slug. Only posts of the same post type that support revisions and aren't already linked to Notion can be adopted.

### Sharing a database with NotionNext

One database can power a NotionNext site and WordPress at the same time. Rows with the `Type` `Post` become posts, and `Page` rows become pages. `Menu`, `SubMenu`, `Notice`, and `Config` rows set up the NotionNext site itself and are not published to WordPress. If your site has a post type with one of these names, rows of that type are published as it.

Of the `Status` values, only `Published` makes a post public. `Invisible` rows are saved as drafts, as WordPress has no status for pages that can be visited but are not listed.

## Sync modes & webhooks

| Mode | When to use it |
| --- | --- |
| **Sync now** | Everyday manual sync. Imports only new and edited pages. |
| **Preview** | Dry run showing exactly which pages **Sync now** would add, update, or check, without modifying anything. |
| **Full sync** | Re-imports every page from scratch. Useful after theme changes, filter updates, or backup restores. |
| **Single-post update** | Click **Update from Notion** in the post list (individually or via bulk actions) or from the WordPress admin bar while viewing a post. |
| **Scheduled sync** | Runs every 10 minutes by default; configurable from hourly to monthly, or manual-only. |
| **Webhook** | Pushes edits from Notion to WordPress almost immediately without waiting for the next cron cycle. |

Only one sync runs at a time. Jobs execute in short, checkpointed steps so they survive timeouts and crashes cleanly. Rate limits and transient Notion outages are retried automatically, and any page that still fails is retried on the next run.

If Notion remains unreachable for 24 hours (for instance, after the token has expired), Foldship sends a single alert email to the site administrator explaining why. You can toggle this under **Sync → Email when syncing stops working**.

### Messages in Slack, Discord, and other chats

Create an incoming webhook for a channel in Slack, Discord, Lark, WeCom, or DingTalk, and paste its address under **Sync → Notifications**. For Telegram, enter `https://api.telegram.org/bot<token>/sendMessage?chat_id=<chat>`, with the token from @BotFather and the ID of a chat that the bot has joined, such as `@mychannel`. **Send a test** shows right away whether it works. You then hear about:

- **Published posts**: one message per sync with titles and links, and one when a scheduled post goes live. Edits to published posts are not announced.
- **Problems**: one message when a scheduled sync could not process something, and no more until a scheduled sync has worked again.

Lark and DingTalk ask for a security setting for the webhook. Choose a keyword and enter `Foldship`, which is part of every message. Signatures are not supported. Any other `https://` address gets the message as JSON with `event`, `site`, `text`, and `posts` or `errors`.

### Fixing delayed scheduled syncs

WordPress's built-in `WP-Cron` only triggers when someone visits your site. On low-traffic sites, or whenever `DISABLE_WP_CRON` is enabled, add a real server cron job to ping `wp-cron.php` every 5 minutes:

```cron
*/5 * * * * curl -s https://your-domain.com/wp-cron.php >/dev/null
```

If you can't add cron jobs to your server, [foldship-edge](https://github.com/Frank-Loong/foldship-edge) does the same from a free Cloudflare Worker.

### Setting up Notion webhooks

Your site must be publicly reachable over HTTPS.

1. Under **Sync**, toggle on **Receive change notifications from Notion**. It activates immediately without clicking Save.
2. Copy the generated webhook URL. In Notion, open your connection's **Webhooks** tab, create a subscription with that URL, and subscribe to page, database, and data source events.
3. Notion sends a verification token right away. Foldship catches and displays it automatically; copy it and paste it back into Notion to complete verification.

<img src="../images/demo-webhook.webp" alt="Demo: automatic webhook verification token capture" width="720">

The status line beneath the token reports when notifications arrive and why any request was rejected. Keep your webhook URL private since it contains a secret path token. If you recreate your Notion subscription later, click **Receive a new one** first before resending the verification token.

If several sites use the same Notion connection, [foldship-edge](https://github.com/Frank-Loong/foldship-edge) passes each notification on to all of them.

### Triggering updates from a Notion button or automation

In addition to the webhooks of a connection, you can attach Notion's **Send webhook** action (available on paid Notion plans) to a page button or database automation using the same Foldship webhook URL. Clicking the button updates that specific page immediately. Because Notion does not sign automation webhooks, Foldship extracts only the page ID and fetches the actual content directly from Notion using your API key.

> [!NOTE]
> Keep scheduled sync enabled alongside webhooks. Webhook deliveries can occasionally be delayed or dropped, and periodic cron sync catches anything missed.

## Field mapping

Under **Fields**, Foldship shows which property in your Notion database maps to each WordPress field. To customize a mapping, enter your property name (comma-separated fallbacks are checked in order, and the first matching property wins). Leave a field blank to let WordPress manage it instead.

| WordPress field | Default property names | Notion property types | Notes |
| --- | --- | --- | --- |
| Title | `Title`, `标题` | Title | Falls back to the database's title property |
| Status | `Status`, `状态` | Status, Select, Checkbox | See status table below |
| Post type | `Type`, `类型` | Select | `Post`, `Page`, or any registered custom post type slug. Falls back to the source's default type; unrecognized values are ignored. Changing it later migrates the post.. Rows typed `Menu`, `SubMenu`, `Notice`, or `Config` set up a NotionNext site and are [not published](#sharing-a-database-with-notionnext) |
| Publish date | `Date`, `日期` | Date | Date-only values default to midnight in your site's timezone; future dates schedule the post |
| Slug | `Slug`, `别名` | Text | URL slug. If left empty, WordPress generates one from the title |
| Author | `Author`, `作者` | Person, Text, Select | Matches WordPress users by email, username, or unique display name; leaves existing author unchanged if no match is found |
| Excerpt | `Summary`, `摘要`, `Excerpt` | Text | |
| Featured image | `Featured Image`, `特色图片` | Files & media, URL | Falls back to the Notion page cover when empty (won't overwrite an image manually picked in WordPress). Clear the field name to disable both |
| Categories | `Categories`, `分类`, `Category` | Multi-select, Select | Auto-creates missing terms. Use `Parent > Child` (with spaces around `>`) for nested categories |
| Tags | `Tags`, `标签`, `Tag` | Multi-select, Select | Auto-creates missing tags |
| Password | `Password`, `密码` | Text | Publishes the post as password-protected |
| Stick to the top of the blog | `Sticky`, `置顶`, `Pinned` | Checkbox | Applies to standard posts only |
| Allow comments | `Comments`, `评论` | Checkbox | Uses WordPress defaults when omitted; non-checkbox properties with this name are ignored |
| Language & translations | `Language`, `语言`; `Translations`, `译文` | Select or Text; Relation | Works with Polylang and WPML; see [Multilingual sites](#multilingual-sites) |
| SEO title, description, focus keyword | `SEO Title`, `SEO Description`, `Focus Keyword` (and Chinese equivalents) | Text | Writes automatically to whichever SEO plugin is active: Yoast SEO, All in One SEO, Rank Math, SEOPress, or The SEO Framework |

| Notion status value | WordPress status |
| --- | --- |
| `Published`, `Publish`, `Public`, `Live`, `已发布`, `公开`, `上线`, or checked checkbox | Published |
| `Pending`, `Pending Review`, `待审`, `待审核` | Pending review |
| `Private`, `私密` | Private |
| Any other value | Draft |
| No status property in database | Uses the source's default status (Draft unless changed) |

Customize status keywords (for example, adding `Done`) under **Fields → What the status means**; Foldship highlights which options exist in your database. Set **All other pages** to **Do not import** if you want unfinished drafts to stay out of WordPress completely (saving API calls and disk space; any previously published post whose status reverts becomes a draft).

<img src="../images/settings-fields.png" alt="Fields screen showing customizable status values" width="720">

**Who wins on conflicts?** Notion is the single source of truth. The body and every mapped property present in your database always mirror Notion, so clearing a value in Notion clears it in WordPress too. Unmapped fields, comments, and unrelated plugin data are preserved. One intentional exception: clearing a slug keeps the post's existing URL so inbound links never break.

**What happens when a URL changes?** WordPress already redirects moved posts; Foldship extends that same 301 redirect tracking to synced hierarchical pages and all of their subpages whenever a slug or parent changes in Notion.

### Custom fields and custom taxonomies

Map any Notion property to a WordPress custom field under **Fields → Custom fields** (for instance, mapping a numeric `Reading time` property to `reading_time`).

- **Advanced Custom Fields (ACF)**: Enter the ACF field name. Foldship automatically formats values (such as date pickers and multi-value checkboxes) to match the ACF field type.
- **Meta Box, Pods, and JetEngine**: Enter the field ID (Meta Box) or field name (Pods, JetEngine). Dates, files, and fields with several options are stored the way each plugin expects. Fields that link to other posts or users, Meta Box taxonomy fields, and JetEngine repeaters are not filled; for terms, use the type **Taxonomy**.
- **Image or file**: Downloads the first file to the Media Library and stores its attachment ID.
- **Taxonomy**: Assigns terms to any registered taxonomy (e.g., `product_cat`), creating missing terms automatically.

### WooCommerce products

A page whose type is `product` becomes a product. Set **Product** as the default type of a database, or add a **Type** property. The page is the description, the excerpt is the short description, and the featured image is the product image. Categories and tags are those of the shop. These properties fill the rest:

| Field | Default property name | Notion property type |
| --- | --- | --- |
| Price | `Price` | Number |
| Sale price | `Sale Price` | Number. Empty ends the offer |
| SKU | `SKU` | Text or Unique ID |
| Stock | `Stock` | Number, or a checkbox for "in stock" |
| More images | `Gallery` | Files & media |

- Properties your database does not have stay under your control in WooCommerce.
- Orders reduce the stock in the shop. Foldship writes the stock again only after you change the number in Notion, so a sync never undoes a sale. The current stock is not sent to Notion.
- Foldship creates simple products. If you turn one into a variable product in WooCommerce, its variations and their prices are managed there, and the texts and images still come from Notion.
- If another product already has the SKU, the sync reports it and stores everything else.

### Writing post URLs back to Notion

Want to see each published permalink directly inside Notion? Add a **URL** or **Text** property to your Notion database and enter its name under **Fields → Address in Notion**. After every sync, Foldship writes the URL of new and updated published posts to that column. This is the only write Foldship ever makes to Notion. It stays off until configured, and requires enabling **Update content** under **Configuration** of your Notion connection.

## Publishing with an AI assistant

On WordPress 6.9 and later, assistants that support the Model Context Protocol (MCP), such as Claude, can work with Foldship. Ask one to "publish this page", and it answers with the address of the post.

1. Install the plugin [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/).
2. Create an application password for an administrator under **Users → Profile → Application Passwords**.
3. Add the site to the configuration of your assistant. It needs Node.js:

```json
{
  "mcpServers": {
    "my-site": {
      "command": "npx",
      "args": ["-y", "@automattic/mcp-wordpress-remote@latest"],
      "env": {
        "WP_API_URL": "https://example.com/wp-json/mcp/mcp-adapter-default-server",
        "WP_API_USERNAME": "admin",
        "WP_API_PASSWORD": "xxxx xxxx xxxx xxxx xxxx xxxx"
      }
    }
  }
}
```

| Ability | What it does |
| --- | --- |
| `foldship/get-status` | Shows the connection, the sources, and the result of the last sync |
| `foldship/preview-sync` | Lists what a sync would create or update |
| `foldship/sync` | Publishes everything that has changed |
| `foldship/publish-page` | Imports one page by its Notion link, and returns its address, status, and problems |
| `foldship/check-page` | Opens a published post like a visitor, and lists missing text, broken files and links, blocks that cannot be shown, and links that still lead to Notion |

Only administrators can use them. An assistant cannot read your API token or change settings through Foldship, and whether a page becomes public still depends on its status in Notion. An application password gives access to everything its user may do on the site, so revoke it when you no longer need it.

## Multilingual sites

Foldship integrates natively with [Polylang](https://wordpress.org/plugins/polylang/) and [WPML](https://wpml.org/):

1. Add a `Language` property to your database and fill in the name or code of a language configured on your WordPress site (e.g., `English`, `en`, `中文`, `zh`).
2. Add a self-referencing Relation property named `Translations` and link equivalent pages across languages (linking from one side is enough).

Each Notion page syncs as a localized post and connects cleanly in your site's language switcher. With Polylang, categories and tags are created in the matching language as well, and subpages inherit their parent page's language.

> [!NOTE]
> The plugin's own admin UI language is independent of post languages; configure it under **Advanced → Plugin language**.

## Content rendering & knowledge bases

See [Supported Content](CONTENT_COMPATIBILITY.md) for the complete block-by-block reference.

- **Formulas & diagrams**: KaTeX, `mhchem`, and Mermaid are bundled locally and loaded only on posts that use them. Mermaid lazy-loads via `IntersectionObserver` only when a diagram scrolls near the viewport. You can optionally serve them from a CDN under **Content**.
- **Code highlighting**: Syntax highlighting for ~50 languages with a one-click copy button. Unlisted languages render cleanly as plain text.
- **Inline databases**: Render with the exact layout, filters, sorts, groups, and visible properties of your first Notion view. Table columns can be sorted by clicking any header. Databases with 10 or more rows get a search box, and lists show 50 rows at first, with a **Show more** button for the rest. Enable **Show all views** under **Content** for interactive view tabs (up to 20 views), or assign specific view links/layouts per database.
- **Databases on your own pages (`[foldship_database]`)**: Show a price list, a schedule, or a team directory on a page that does not come from Notion. Under **Content → Databases on your own pages**, paste the link of a database or of one of its views, save, and copy its shortcode:
  ```text
  [foldship_database link="https://www.notion.so/…?v=…"]
  ```
  Only databases in this list can be shown, and everybody who can see the page sees all rows of the view. Scheduled syncs update the rows; after a manual sync they follow in the background. If Notion cannot be reached, the last state stays.
- **Maps**: Load OpenStreetMap tiles lazily with numbered pins and a linked place list.
- **Subpages & knowledge base navigation (`[foldship_nav]`)**: Subpages publish as their own WordPress pages, keeping their hierarchy, visibility, and password protection. To display a collapsible navigation tree in a sidebar, template, or page body, insert the shortcode:
  ```text
  [foldship_nav]
  ```
  By default it detects the root page of the current synced hierarchy, opens the active page's ancestor branches automatically, and works without JavaScript. Optional attributes:
  - `root`: WordPress post ID or Notion page ID/link (useful when placing the nav on a non-synced page)
  - `depth`: Maximum nesting levels to display (`0` for unlimited)
  - `show_root`: Set to `no` to hide the root title header and show only child pages
- **Internal links & block anchors**: Links to synced pages rewrite automatically to your WordPress permalinks; deep links to a specific block scroll straight to it and auto-expand any enclosing toggles or tabs. Links to unsynced pages still open in Notion.
- **Media & attachments**: Files uploaded to Notion are mirrored once to the Media Library (up to 50 MB) before their signed links expire. SVGs are sanitized to strip scripts and external references; embedded HTML files render inside a sandboxed iframe rather than being stored in uploads.
- **External images**: Hotlinked directly with `loading="lazy"` and `referrerpolicy="no-referrer"`. Enable **Store images from other websites, too** under **Content** to mirror them locally. Featured images are always stored locally so WordPress thumbnails work properly.
- **Smaller images**: **Reduce the size of new images** under **Content** converts JPEG and PNG to WebP, and limits the width to 1920 pixels. It is off by default, because the original is not kept. Images already in the media library stay as they are, and so does a file that would not get smaller. The server needs WebP support in GD or Imagick.
- **Covers for posts without an image**: **Make covers for posts without an image** under **Content** draws a featured image of 1200 × 630 pixels with the title, the first category, the site name, and the color of your block theme. Social networks show it when your SEO plugin passes the featured image on. An image or cover in Notion, or one you choose in WordPress, always comes first. A new title makes a new cover; pages and products get none. Your server draws the covers and needs GD with FreeType. The font, Noto Sans, is downloaded from Google Fonts when you turn this on, and another one if a title is in a different script. Titles in Hindi, Bengali, and other Indic scripts cannot be drawn.

  <img src="../images/covers.webp" width="800" alt="Four covers with titles in English, Chinese, Japanese, and Arabic">

- **Files in Cloudflare R2**: With [foldship-edge](https://github.com/Frank-Loong/foldship-edge), new images and attachments go to a bucket of yours instead of the uploads folder. Enter its address under **Content → Store new files in Cloudflare R2**. The media library still lists them, and deleting one there deletes it in R2. WordPress makes no smaller sizes of them. If the bucket cannot be reached, a file stays on your server. For S3 and others, see the filter `foldship_store_file` in the [Developer guide](DEVELOPER_GUIDE.md).
- **Embeds**: WordPress core oEmbed providers (X, Spotify, YouTube, etc.) and domains in your allowlist render inline; everything else falls back to a clean bookmark card.
- **Output format**: Choose **HTML** or **Blocks** (Gutenberg) under **Content**. Both look identical to visitors; **Blocks** lets you inspect individual core blocks inside the block editor.
- **Page caches**: After a sync, the cached copies of changed posts are cleared in WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, FlyingPress, SiteGround Speed Optimizer, and Cache Enabler. The Cloudflare plugin, Nginx Helper, and Breeze notice changed posts on their own, if clearing on changes is enabled in their settings.
- **Modified timestamps**: Posts preserve Notion's `last_edited_time` rather than the time the sync ran.

## Deletions & recovery

- A post is moved to the WordPress trash (or switched to draft, depending on **Sync → What to do**) only when Notion explicitly confirms the source page is in the trash.
- Network timeouts, rate limits, revoked access, or swapping API keys never delete posts.
- Restoring a trashed page in Notion brings the WordPress post back with its original URL and comments intact.
- Manually trashing a post in WordPress keeps it in the trash until its source page is edited again in Notion.
- To shield a specific post from deletion permanently, check **Keep when deleted in Notion** in the **Notion** sidebar panel on its edit screen.

## Troubleshooting

Start with the per-page errors listed on **Overview**, then inspect the logs under **Advanced**. **Tools → Site Health** also flags connection and cron issues. For deeper diagnostics, temporarily switch **Record** to **Everything (for troubleshooting)**, reproduce the problem, and switch it back when done.

| Symptom | What to check |
| --- | --- |
| Invalid API key | The token may have expired or been replaced. Copy the full API token again from **Configuration** of your connection in Notion, and make sure the connection still exists. |
| Your server cannot reach Notion | Run [foldship-engine](https://github.com/Frank-Loong/foldship-engine#wordpress) on another machine. It reads Notion there and sends the pages to your site. |
| Database or page not found | Choose the database or page under **Content access** of your connection in Notion. Wait a few seconds and click **Look again**. |
| Syncing a database creates one page instead of posts | You pasted the URL of the parent page containing an inline database rather than the database itself. Open the database as a full page and copy its URL. |
| Pages publish as drafts or don't appear | Verify your status property name and allowed publish values under **Fields**. |
| Subpages take a while to update | Notion doesn't emit subpage edits in database queries, so cron checks up to 100 subpages per run. Set up a webhook for instant updates. |
| An uploaded Notion image is missing | Check **Advanced → Logs**: the download may have timed out, used a disallowed MIME type, or exceeded 50 MB. Failed files retry automatically on the next sync. |
| An external image doesn't load | The remote host likely blocks hotlinking. Enable **Store images from other websites, too** under **Content**. |
| Formulas or diagrams show raw source | Check for LaTeX or Mermaid syntax errors first. Otherwise check the browser console and verify your theme calls `wp_footer()`. |
| "Scheduled tasks are late" warning | Set up a server cron job for `wp-cron.php` (see [Fixing delayed scheduled syncs](#fixing-delayed-scheduled-syncs)). |
| Notion can't verify the webhook | Your site must be publicly reachable over HTTPS. Foldship self-tests the endpoint when you turn webhooks on and tells you if a firewall, security plugin, or CDN blocks `/wp-json/`. |
| No webhook notifications arrive | Confirm the webhook URL configured in Notion matches the one shown under **Sync** exactly. |
| Webhook requests are rejected | Check the rejection reason shown below the verification token. After creating a new Notion subscription, click **Receive a new one** and re-verify. |
| Visitors still see outdated content | Foldship clears popular page caches automatically; if you use a custom reverse proxy or CDN caching HTML, purge its cache (or hook into `foldship_sync_finished`). |
| "GitHub did not answer" when checking updates | Your server couldn't reach GitHub (details appear in parentheses). Download the latest ZIP from [Releases](https://github.com/Frank-Loong/Foldship/releases) and upload it under **Plugins → Add New**. Your settings remain intact. |

To verify your server can reach Notion's API from the command line:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://api.notion.com/v1/users/me
```

An HTTP `401` confirms connectivity (expected since the test request sends no token).

## Advanced

- **Simultaneous requests**: Defaults to `5` and throttles down automatically if Notion rate-limits your site. Most sites never need to change this.
- **Database index**: On large sites (tens of thousands of posts), create the optional `postmeta` index under **Advanced** to speed up Notion-ID lookups.
- **WP-CLI**:

  | Command | Action |
  | --- | --- |
  | `wp notion sync` | Incremental sync of new and edited pages (`--full` re-imports everything) |
  | `wp notion sync --dry-run` | Lists what a sync would change without modifying any posts |
  | `wp notion update 42 43` | Force-updates specific WordPress post IDs from Notion |
  | `wp notion check 42 43` | Opens published posts like a visitor and lists their problems |
  | `wp notion status` | Checks Notion connectivity for each source and prints last/next sync times |

- **Updates**: New releases show up under **Dashboard → Updates** (pre-releases are offered only if you're already running one). WordPress checks GitHub twice daily without sending your site URL, or you can check immediately under **Help → Check for updates**.
- **Developer hooks**: Filters and actions are documented in the [Developer Guide](DEVELOPER_GUIDE.md#hooks).
- **Logs**: Stored under `wp-content/uploads/foldship-logs/` with unguessable filenames and rotated automatically (30 days by default). API keys are never written to logs.
- **Uninstalling**: Removes plugin settings and logs while preserving all synced posts and media so you can reinstall anytime. To wipe synced content as well, enable **Delete all content with the plugin** under **Advanced** before deleting Foldship.

## Getting help

Open an issue on [GitHub Issues](https://github.com/Frank-Loong/Foldship/issues) and include your WordPress, PHP, and Foldship versions, steps to reproduce the problem, and the relevant log snippet (remember to redact any private page titles or URLs before posting).
