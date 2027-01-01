[Foldship](../README.md) · **User guide** · [Supported content](CONTENT_COMPATIBILITY.md) · [How it works](PROJECT_OVERVIEW.md) · [Developer guide](DEVELOPER_GUIDE.md) · [中文](Wiki.zh_CN.md)

# User guide

- [Requirements](#requirements)
- [Getting started](#getting-started)
- [Ways to sync](#ways-to-sync)
- [Field mapping](#field-mapping)
- [Several languages](#several-languages)
- [How content is shown](#how-content-is-shown)
- [Deleting and restoring](#deleting-and-restoring)
- [Troubleshooting](#troubleshooting)
- [Advanced](#advanced)
- [Getting help](#getting-help)

## Requirements

| Item | Requirement |
| --- | --- |
| WordPress | 6.0 or later |
| PHP | 8.0 or later with `curl`, `mbstring` and `json`; `dom` is recommended (it reads the details for link cards) |
| Database | MySQL or MariaDB |
| Network | The server can reach `api.notion.com` and the file addresses of Notion (`*.amazonaws.com`) |
| Notion | You can create an integration and connect it to the database |

If your site already has content, try the first sync on a staging site.

## Getting started

### 1. Prepare a Notion database

Use a database you already have, or duplicate a template:

- [English template](https://frankloong.notion.site/22a7544376be80799930fc75da738a5b?v=22a7544376be819793c8000cc2623ae3&source=copy_link)
- [Chinese template](https://frankloong.notion.site/22a7544376be808abbadc3d09fde153d?v=22a7544376be813dba3c000c778c0099&source=copy_link)
- The [English template](https://www.notion.so/tanghh/7c1d570661754c8fbc568e00a01fd70e?v=8c801924de3840b3814aea6f13c8484f&pvs=4) of [NotionNext](https://github.com/tangly1024/NotionNext) uses the same property names, so one database can feed both sites

<img src="../images/template.png" alt="English template" width="600">

A title property is all a database needs. Without a status property, every page is saved as a draft.

You can also do without a database: choose a normal page, and it is published with all of its subpages in the same hierarchy. This suits manuals and knowledge bases. Such pages have no properties, so only their title and cover are used.

### 2. Create an integration

1. Open the [Notion integrations page](https://www.notion.so/profile/integrations) and create an internal integration in the workspace of the database.
2. It only needs the capability to read content. To set the author of a post from Notion, also allow it to read user information including email addresses. The plugin changes nothing in Notion, unless you let it [write addresses back](#the-address-of-a-post-in-notion).
3. Copy the secret of the integration. It starts with `ntn_` or `secret_`.

<img src="../images/notion-internal-integration-key.png" alt="Copy the secret" width="600">

### 3. Give it access to the database or page

Open the database or page, and add the integration under "Connections" in the "···" menu at the top right.

<img src="../images/notion-database-id.png" alt="Connect the integration to the database" width="600">

### 4. Install the plugin

Download `foldship-<version>.zip` from [Releases](https://github.com/Frank-Loong/Foldship/releases). In WordPress, upload it under **Plugins → Add New → Upload Plugin** and activate it.

Or use WP-CLI:

```bash
wp plugin install foldship-<version>.zip --activate
```

### 5. Connect and sync

1. Open **Foldship** and paste the key. The databases and pages it can read appear below; choose one. Something you have just shared can take a moment to appear: choose **Look again**, or paste its link.
2. Choose **Connect and sync**. If something is wrong, the reason appears below the field.

You can leave the page once the sync has started; it continues in the background. The overview then shows how many pages were added, updated, removed or failed, with the reason for each failure.

<img src="../images/settings-overview.png" alt="Overview" width="720">

<img src="../images/demo-setup.webp" alt="Recording: connecting a database" width="720">

Add more databases and pages under **Connection**. Those that are not in use yet are listed there, one click away. Each one can have its own post type, and a status for pages without a status property. All databases share the field names.

<img src="../images/settings-connection.png" alt="Key and databases" width="720">

### Publishing only some pages of a database

Open the database under **Connection**, and enter a property and a value under **Only some pages**. Some examples:

| Property | Value | Published are |
| --- | --- | --- |
| `Site` | `Blog` | Pages with the option "Blog", even if they have others, too. Another site can use the same database with the value `Shop` |
| `Category` | `News, Events` | Pages with at least one of the two |
| `Publish` | | Pages on which the box is checked. For other types of properties: pages on which it is filled in |

Everything else stays in Notion. A page that no longer has the value becomes a draft. If the property is renamed or deleted in Notion, the sync stops with a message, and your posts stay as they are.

### Keeping the key out of the database

To keep the key out of the WordPress database, put it in `wp-config.php`:

```php
define( 'FOLDSHIP_API_KEY', 'ntn_…' );
```

### If your site already has posts

Normally, every Notion page creates a new post. If a post already exists in WordPress, switch on **Take over posts with the same slug** under **Fields** first, and enter the slug of the post in the slug property in Notion. The sync then updates that post: its address and comments stay, and its former text is kept as a revision. Its status follows Notion, too, so enter the slug once the page is ready to be public. Only posts of the same type that support revisions and are not connected to Notion yet are taken over.

## Ways to sync

| Way | Description |
| --- | --- |
| **Sync now** | Only processes changed pages. For everyday use |
| **Preview** | Lists the pages that **Sync now** would add or update, and their status. Changes nothing |
| **Full sync** | Imports every page again. For when you suspect that something is out of step |
| **Single posts** | **Update from Notion** in the post list, for one post or for several through the bulk actions. Also in the toolbar when you look at the post on your site |
| **Scheduled sync** | Every 10 minutes by default. Can be set from hourly to monthly, or to manual only |
| **Webhook** | Updates a page shortly after it changes in Notion, without waiting for the schedule |

Only one sync runs at a time. It works in short steps and continues where it stopped after a timeout or crash. Rate limits and temporary errors of Notion are retried; pages that still fail are tried again by the next sync.

If Notion cannot be read for a day, for example because the integration was removed, the administrator of the site gets one email with the reason. Turn it off with **Email when syncing stops working** under **Sync**.

### Scheduled syncs do not run on time

Scheduled tasks in WordPress depend on visits to the site. If your site has few visitors, or sets `DISABLE_WP_CRON`, let your server request `wp-cron.php` regularly:

```
*/5 * * * * curl -s https://your-domain/wp-cron.php >/dev/null
```

### Setting up the webhook

The site must be reachable from the internet through HTTPS.

1. Under **Sync**, switch on **Receive change notifications from Notion**. It works at once, without saving.
2. Copy the address that appears. On the **Webhooks** page of your Notion integration, create a subscription with it, and select the events for pages, databases and data sources.
3. Notion sends a verification token right away. It appears in the settings by itself; copy it, and paste it back into Notion.

<img src="../images/demo-webhook.webp" alt="Recording: the token appears by itself" width="720">

The line below the token shows whether notifications arrive, and why one was refused. The address contains a secret, so do not publish it. If you create another subscription later, choose **Receive a new one** first.

### Publishing with a button in Notion

Besides the webhook of the integration, you can add the action "Send webhook" to a button or a database automation in Notion, with the same address. One click then updates that page. Notion offers this action on paid plans only. Such requests are not signed, so the plugin only uses the page ID from them, and reads the content from Notion with your key.

Keep the scheduled sync enabled as well: notifications can be late or get lost, and the schedule picks up what they missed.

## Field mapping

**Fields** shows which property of your database is used for each field. To use another one, enter its name. Separate alternatives with commas; the first one that exists is used. Leave a field blank to turn it off.

| WordPress field | Default property names | Notion property type | Notes |
| --- | --- | --- | --- |
| Title | `Title`, `标题` | Title | Falls back to the title property of the database |
| Status | `Status`, `状态` | Status, select, checkbox | See below |
| Post type | `Type`, `类型` | Select | `Post`, `Page`, or the name of a custom post type. Without one, the choice for the database applies. A later change moves the post; words that are not a post type change nothing |
| Publish date | `Date`, `日期` | Date | A date without a time means midnight in the time zone of the site; future dates are scheduled |
| Slug | `Slug`, `别名` | Text | The end of the address. If empty, WordPress derives it from the title |
| Author | `Author`, `作者` | Person, text, select | Matched with WordPress users by email address, user name or display name. Without a match the author stays |
| Excerpt | `Summary`, `摘要`, `Excerpt` | Text | |
| Featured image | `Featured Image`, `特色图片` | File, URL | Without a value, the cover of the page is used. An image chosen in WordPress is not replaced by a cover. Leave the name blank to use neither |
| Categories | `Categories`, `分类`, `Category` | Multi-select, select | Missing categories are created. `Recipes > Cakes`, with spaces around the `>`, is the category "Cakes" in "Recipes" |
| Tags | `Tags`, `标签`, `Tag` | Multi-select, select | |
| Password | `Password`, `密码` | Text | If set, the post is published with this password |
| Stick to the top of the blog | `Sticky`, `置顶`, `Pinned` | Checkbox | For posts, not for pages |
| Allow comments | `Comments`, `评论` | Checkbox | Without this property, the setting in WordPress applies. A text property of this name is ignored |
| Language, translations | `Language`, `语言`; `Translations`, `译文` | Select or text; relation | For Polylang or WPML, see [Several languages](#several-languages) |
| SEO title, description, keyword | `SEO Title`, `SEO Description`, `Focus Keyword` | Text | For Yoast SEO, All in One SEO, Rank Math, SEOPress or The SEO Framework, whichever is active |

| Notion status | WordPress |
| --- | --- |
| `Published`, `Publish`, `Public`, `Live`, `已发布`, `公开`, `上线`, or a checked box | Published |
| `Pending`, `Pending Review`, `待审`, `待审核` | Pending review, to be approved in WordPress |
| `Private`, `私密` | Private |
| Any other value | Draft |
| No status property | As chosen for the database; draft by default |

**What the status means** under **Fields** changes these values, for example to `Done`. The page shows which of them your database has. With **All other pages** set to **Do not import**, unfinished pages stay in Notion: they need no requests, and their images are not stored. If such a page has a post already, it becomes a draft.

<img src="../images/settings-fields.png" alt="Fields: the values that publish a page" width="720">

**Who wins?** Notion is the only source of content. The text, and every mapped field that exists in the database, always match Notion; clearing one there clears it in WordPress. Fields that the database does not have, comments, and data of other plugins are left alone. An emptied slug is an exception: the address stays, so that links keep working.

**What if an address changes?** WordPress leads visitors from the former address of a post to the new one. The plugin does the same for pages from Notion, and for the subpages that move with them.

### Custom fields

Any Notion property can be saved as a WordPress custom field for your theme or other plugins, for example "Reading time" (number) as `reading_time`.

- **Advanced Custom Fields**: enter the name of the field. The value is stored in the format of its type.
- **File** stores the first file in the media library, and its ID in the field.
- **Taxonomy** assigns terms. Enter the name of the taxonomy, for example `product_cat`. Missing terms are created.

### The address of a post in Notion

If you would like to see in Notion where a page has been published, add a property of the type URL or text to your database, and enter its name under **Fields → Address in Notion**. After each sync, the plugin writes the address of new and changed posts there. This is the only thing it ever changes in Notion, and it is off until you enter a name. The integration needs the capability to update content for it.

## Several languages

The posts of a site with [Polylang](https://wordpress.org/plugins/polylang/) or [WPML](https://wpml.org/) get their language from Notion:

1. Give the database a property `Language`, and enter the name or code of a language that is set up on your site, for example `English` or `en`.
2. Add a relation named `Translations` from the database to itself, and connect the pages that say the same in different languages. Connecting one of them is enough.

Each page becomes a post of its own, and the language switcher of your site leads from one to the other. With Polylang, categories and tags are created in the language of the post, too. Subpages have the language of their parent.

The language of the settings has nothing to do with this; choose it under **Advanced → Plugin language**.

## How content is shown

[Supported content](CONTENT_COMPATIBILITY.md) lists how each kind of Notion block is converted.

- **Formulas and diagrams**: KaTeX, mhchem and Mermaid are part of the plugin and are only loaded on pages that contain formulas or diagrams; Mermaid, which is large, when a diagram comes into view. They can be loaded from a CDN instead.
- **Code** is highlighted for about 50 languages and has a button to copy it. Other languages are shown as plain text.
- **Inline databases** keep the layout, filter, order, groups and visible properties of their first view in Notion. Under **Content**, choose **Show all views** to get tabs for all of them (up to 20), or pick a view or layout for individual databases.
- **Maps** load their tiles from OpenStreetMap when a visitor scrolls to them.
- **Subpages** are published as pages of their own. They keep their hierarchy, and share the visibility and password of their parent.
- **Links** to synced pages point to your site, and links to a block lead to the same block there. Links to other Notion pages still lead to Notion.
- **Images and files** uploaded to Notion are stored in the media library once each, up to 50 MB, because Notion's links expire after about an hour. Scripts and outside addresses are removed from SVG images. HTML files are shown in a sandbox and not stored.
- **Images from other websites** load from their own address. To store them as well, choose **Store images from other websites, too** under **Content**. Featured images are always stored, because WordPress needs a file.
- **Embeds**: websites that you allow, and those that WordPress supports itself, such as X and Spotify, are shown in place. Other websites appear as a card with title and image.
- **Format**: HTML or blocks of the block editor. Both look the same to visitors. Texts, lists, quotes, images and dividers become the editor's own blocks, everything else an HTML block.
- **Modification date**: posts have the date of the last edit in Notion, not that of the sync.

## Deleting and restoring

- A post is moved to the WordPress trash (or changed to a draft, or left alone, as you prefer) only when Notion explicitly reports that its page is in the trash.
- Network errors, rate limits, revoked access and a changed secret never remove a post.
- If you restore the page in Notion, its post returns with the same address and comments.
- A post that you put in the trash in WordPress stays there until its page is edited in Notion.
- To protect a post from being removed, choose so in the **Notion** box of its editor.

## Troubleshooting

Look at the reasons in the overview first, then at the log under **Advanced**. **Tools → Site Health** also reports problems with the connection. If you need more detail, set **Record** to **Everything**, reproduce the problem, and change it back.

| Symptom | Check |
| --- | --- |
| The secret is not valid | Copy it again and make sure that the integration still exists |
| The database or page is not found | Add the integration to its "Connections" in Notion. If you have just done so, wait a moment and choose **Look again** |
| Instead of the posts in a database, a single page appears | The link leads to the page that contains the database. Use the link to the database itself |
| Pages end up as drafts, or do not appear | Check the name and value of the status property, see [Field mapping](#field-mapping) |
| Subpages update slowly | Notion does not report changes of subpages by itself. The scheduled sync checks up to 100 of them per run; with the webhook they follow quickly |
| An image uploaded to Notion is missing | The server could not download the file, its type is not allowed, or it exceeds 50 MB. The log has the reason, and the next sync tries again |
| An image from another website is missing | That website may refuse to show its images elsewhere. Store them on your site instead, see [How content is shown](#how-content-is-shown) |
| A formula or diagram shows its source | This happens when the syntax is not valid. Otherwise look at the browser console, and make sure that your theme calls `wp_footer()` |
| "Scheduled tasks are late" | See [Scheduled syncs do not run on time](#scheduled-syncs-do-not-run-on-time) |
| Notion cannot verify the webhook | The site must be public and use HTTPS. The settings test the address when you switch the webhook on, and tell you if a security plugin, firewall or CDN blocks it |
| No notifications arrive at all | Compare the address in Notion with the one in the settings. They must be the same |
| Notifications are refused | The reason is below the token in the settings. After creating a new subscription, choose **Receive a new one** and verify again |
| Visitors see old content | Clear the cache of your caching plugin or CDN |
| "GitHub did not answer" when checking for updates | The server cannot reach GitHub; the reason is in brackets. Download the ZIP file from the [releases](https://github.com/Frank-Loong/Foldship/releases) and upload it under **Plugins → Add New Plugin**. The settings stay |

Check whether your server can reach Notion:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://api.notion.com/v1/users/me
```

`401` means that it can (the request contains no secret).

## Advanced

- **Simultaneous requests**: 5 by default, and reduced automatically when Notion limits the rate. There is usually no need to change it.
- **Database index**: with tens of thousands of posts, an index can be created under **Advanced** to find posts faster.
- **WP-CLI**:

  | Command | Purpose |
  | --- | --- |
  | `wp notion sync` | Import new and edited pages; `--full` imports every page |
  | `wp notion sync --dry-run` | List what a sync would do, without changing anything |
  | `wp notion update 42 43` | Import single posts again |
  | `wp notion status` | Show whether Notion can be reached, and when the last sync ran |

- **New versions** appear under **Dashboard → Updates**, like those of other plugins. Beta versions are only offered if you already use one. WordPress asks GitHub twice a day, without telling it the address of your site. To ask right away, choose **Help → Check for updates**.
- **Hooks** for developers are described in the [developer guide](DEVELOPER_GUIDE.md#hooks).
- **Logs** are stored in `wp-content/uploads/foldship-logs/` under names that cannot be guessed, for 30 days by default. The secret is never logged.
- **Uninstalling** removes settings and logs. Posts and files stay by default, and syncing can continue after a new installation. To remove them too, choose so under **Advanced** first.

## Getting help

Report problems in the [GitHub issues](https://github.com/Frank-Loong/Foldship/issues) with your versions of WordPress, PHP and the plugin, the steps to reproduce the problem, and the relevant part of the log. Check the log for page titles or links that you do not want to publish.
