[Foldship](../README.md) · [User Guide](Wiki.md) · [Supported Content](CONTENT_COMPATIBILITY.md) · [Architecture](PROJECT_OVERVIEW.md) · [Developer Guide](DEVELOPER_GUIDE.md) · [中文](MIGRATING_FROM_WP_SYNC-zh_CN.md)

# Migrating from WP Sync for Notion to Foldship

This guide moves a site from WP Sync for Notion to Foldship without publishing anything twice. Foldship takes over the posts the old plugin created, so each one keeps its ID, URL, comments, and revisions.

- [Do you need to migrate?](#do-you-need-to-migrate)
- [Before you start](#before-you-start)
- [1. Deactivate WP Sync for Notion](#1-deactivate-wp-sync-for-notion)
- [2. List your existing posts](#2-list-your-existing-posts)
- [3. Create a Notion connection](#3-create-a-notion-connection)
- [4. Set up Foldship without syncing yet](#4-set-up-foldship-without-syncing-yet)
- [5. Match Notion pages to posts](#5-match-notion-pages-to-posts)
- [6. Preview, then sync](#6-preview-then-sync)
- [7. Check the result and go live](#7-check-the-result-and-go-live)
- [8. Clean up](#8-clean-up)
- [Troubleshooting](#troubleshooting)

## Do you need to migrate?

*Status checked on January 2, 2027.*

On November 22, 2026, backdoored releases of six WP connect plugins, including WP Sync for Notion 1.7.4, were submitted to WordPress.org ([CVE-2026-135202](https://www.cve.org/CVERecord?id=CVE-2026-135202), CVSS 9.8). WordPress.org's release hold stopped them before they reached any site. Three of the six plugins have since been restored. WP Sync for Notion remains [temporarily closed](https://wordpress.org/plugins/wp-sync-for-notion/) (closed as of December 21, 2026) pending a full review, and the vendor has submitted a clean version, 1.7.5. The vendor keeps an [incident page](https://wpconnect.co/security-incident-november-2026/) up to date.

**If you installed the plugin from WordPress.org, you did not receive the backdoored release.** You don't need to clean up your site, and waiting for 1.7.5 is a reasonable choice. Until the review is finished, though, the free version can't be installed or updated from WordPress.org.

<details>
<summary><strong>Only if you installed 1.7.4 from somewhere else</strong> (a GitHub ZIP or a preview build, for example)</summary>

Treat the site as compromised until you have checked it:

1. Look for the file `wp-content/plugins/wp-sync-for-notion/includes/airwp-online.php`. Clean versions don't have it.
2. Look for options that start with `airwp_`, scheduled events you don't recognize, and PHP files in `wp-content/uploads`:

   ```bash
   wp option list --search='airwp_*' --fields=option_name
   wp cron event list
   find wp-content/uploads -name '*.php'
   ```

   Some plugins keep harmless PHP files in `uploads`, often an empty `index.php`. Look into anything else.
3. Search your server's outbound request logs for `tascredit-pay.com`, if your host keeps them.
4. Delete the plugin and run a full malware scan. If anything turns up, restore a backup from before the installation.
5. Change your WordPress, database, and hosting passwords, replace the salts in `wp-config.php`, and revoke the Notion token the plugin used.

Finish this before you migrate. Moving to another plugin does not remove a backdoor.

</details>

## Before you start

- **Requirements:** WordPress 6.0 or later and PHP 8.0 or later.
- **Use a staging copy first.** Run the whole migration there, then repeat it on the live site.
- **Back up the database and `wp-content/uploads`.** WordPress revisions keep the old text of each post, but not its old status, categories, or tags.
- **Keep revisions enabled.** Foldship only takes over a post if WordPress can save its former text as a revision.

What happens to each post that Foldship takes over:

| | After the migration |
| --- | --- |
| Post ID, comments, existing revisions | Kept |
| URL | Kept, as long as the slug and parent stay the same. If your permalinks contain the date or category, those have to match in Notion, too |
| Title and body | Replaced with the current version from Notion; the former text is saved as a revision |
| Status, date, excerpt, categories, tags | Follow Notion if the database has a matching property, otherwise kept |
| Featured image | Kept, unless the database has a `Featured Image` property with a file in it |
| Other custom fields and plugin data | Kept, unless you map them in Foldship |

> [!IMPORTANT]
> A matching property that is empty counts as a value. If your database has a `Tags` column and a row leaves it blank, the post loses its tags. See [Field mapping](Wiki.md#field-mapping) for the property names Foldship looks for. To leave a field to WordPress, clear its name under **Fields**.

## 1. Deactivate WP Sync for Notion

Deactivate the plugin under **Plugins**, but don't delete it yet. Deactivating stops its scheduled syncs and leaves your posts where they are.

Do this **before you move or reorganize anything in Notion**. With the sync strategy **Add, Update & Delete**, the old plugin permanently deletes posts whose pages are no longer part of its connection, and they don't go to the trash first.

## 2. List your existing posts

WP Sync for Notion stores the Notion page ID with every post it creates. With [WP-CLI](https://wp-cli.org/), you can list those posts:

```bash
wp post list --post_type=post,page --meta_key=_notion_wp_sync_record_id \
  --fields=ID,post_type,post_parent,post_name,post_title,post_status
```

Add your own post types to `--post_type` if you use any. `post_name` is the slug. Save this list so you can compare it with the result later. Without WP-CLI, you can find each slug in the post list under **Quick Edit**.

If you used the `[notion_wp_sync_content]` shortcode, also find the posts that contain it. It stops working once the old plugin is inactive, so you will need to replace it:

```bash
wp post list --post_type=any --s='[notion_wp_sync_content' --fields=ID,post_title
```

## 3. Create a Notion connection

Your Notion pages and databases stay as they are. Foldship only needs permission to read them.

1. In Notion, open [**Developer connections**](https://app.notion.com/developers/connections), create a connection with **API token** as the authentication method, and keep **Read content** as its only capability.
2. Under **Content access**, select the same databases or pages that the old plugin synced.
3. Copy the **API token** from **Configuration**.

Use a new connection rather than the old plugin's token, so you can revoke the old one at the end. The [User Guide](Wiki.md#2-create-a-connection-in-notion) covers these steps in more detail.

## 4. Set up Foldship without syncing yet

[Download Foldship](https://github.com/Frank-Loong/Foldship/releases/latest), upload the ZIP under **Plugins → Add New → Upload Plugin**, and activate it.

> [!WARNING]
> Don't click **Connect and sync** on the first screen. It starts importing right away, and taking over existing posts is **off by default**, so you would get a second copy of everything.

Open **Foldship** and change these settings in order. Save once, at the end:

1. **Fields → Posts that exist already:** turn on **Take over posts with the same slug**.
2. **Sync → Frequency:** choose **Manual only**, so that no scheduled sync starts before you're ready.
3. **Connection:** paste the API token, click **Add database or page**, and add what the old plugin synced. For a database, set the default post type to the type of your existing posts.
4. Click **Save**.

Then check **Fields → What the status means**. If your database has a `Status` property, its values decide what is public. By default, `Published`, `Publish`, `Public`, and `Live` publish a page, `Private` and `Pending` keep their meaning, and any other value makes it a draft. **A live post turns into a draft if its Notion status is, say, `Done`**, unless you add `Done` to the published values. Without a status property, existing posts keep their current status.

## 5. Match Notion pages to posts

Foldship takes over a post when the slug, post type, and parent all match, and the post isn't linked to Notion through Foldship yet. Choose the option that fits how you synced before.

### Option A: a `Slug` property in Notion

This works for databases, and for any post on your site, including ones you wrote in WordPress.

1. Add a text property named `Slug` to the database, or reuse the one you already have. If it has another name, enter that name under **Fields**.
2. Copy each `post_name` from step 2 into the matching row.

Posts below a parent page can't be matched this way. Use option B for those.

### Option B: reuse the IDs the old plugin stored

Use this if you synced individual Notion pages, as the free version does. Pages outside a database have no properties, so there is nowhere to enter a slug. It also saves you from filling in slugs for a large database.

Create the file `wp-content/mu-plugins/foldship-migration.php` (and the `mu-plugins` folder, if it doesn't exist):

```php
<?php
/**
 * Plugin Name: Foldship migration helper
 * Description: Matches Notion pages to the posts WP Sync for Notion made from them. Delete it after the migration.
 */
add_filter( 'foldship_metadata', function ( $metadata, $page ) {
	if ( ! empty( $metadata['slug'] ) ) {
		return $metadata; // A slug entered in Notion wins.
	}
	$posts = get_posts( array(
		'post_type'   => 'any',
		'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
		'meta_key'    => '_notion_wp_sync_record_id',
		'meta_value'  => $page['id'],
		'numberposts' => 1,
	) );
	if ( $posts && '' !== $posts[0]->post_name ) {
		$metadata['slug']        = $posts[0]->post_name;
		$metadata['post_type']   = $posts[0]->post_type;
		$metadata['post_parent'] = $posts[0]->post_parent;
	}
	return $metadata;
}, 10, 2 );
```

For every Notion page without a slug, the helper looks up the post the old plugin made from it and passes that post's slug, type, and parent to Foldship. Foldship then takes the post over as usual. This needs the posts to show up in the list from step 2. Drafts that never had a slug are not matched.

## 6. Preview, then sync

On **Overview**, click **Preview**, or run:

```bash
wp notion sync --dry-run
```

Nothing is changed yet. Look at the action for each page:

- **Update:** Foldship found the existing post and will take it over.
- **New** (`create` in WP-CLI): Foldship found no match and will create a new post. If the post already exists, go back to step 5 and check the slug, post type, and parent.

Two things to know when reading the preview:

- It shows the status from Notion. If the database has no status property, it shows the default status of the source, but posts that are taken over still keep their own.
- Subpages are only found during the sync itself, so for a page with subpages, the preview lists just the top page. Check the subpages on staging.

When the list looks right, click **Sync now**.

## 7. Check the result and go live

1. Run the command from step 2 again and compare. The IDs, slugs, and statuses should be the same, and there should be no new slugs ending in `-2`.
2. Open a few posts, including one with comments and one with images. `wp notion check 42 43` loads published posts the way a visitor does and reports missing text, broken media, and leftover Notion links.
3. If you used the helper from option B, delete `foldship-migration.php`. The posts are linked now, and the next sync leaves them in place.
4. Repeat steps 1 to 7 on the live site.
5. Set **Sync → Frequency** back to **Every 10 minutes**, or [set up a webhook](Wiki.md#setting-up-notion-webhooks) for changes to arrive almost immediately.

From now on you can change a slug in Notion, and visitors to the old URL are sent to the new one with a 301 redirect. WordPress does this for posts, and Foldship adds it for pages and everything below them, including when a page moves to another parent. Wait until the migration is finished before you rename anything, because the slug is what connects a page to its post.

You can bring back the former text of a single post from its revisions, but the next edit in Notion replaces it again. To undo the whole migration, restore the backup.

## 8. Clean up

Once the live site has run for a few days:

1. Delete WP Sync for Notion under **Plugins**. Version 1.7.2 has no uninstall routine, so your posts stay, and so do its settings and the Notion token saved in them.
2. Delete the old connection in Notion under [**Developer connections**](https://app.notion.com/developers/connections). This makes the saved token useless.
3. Delete the old log folder, `wp-content/uploads/notionwpsync-logs`.
4. Optionally, remove images you no longer need. Foldship saves its own copy of each Notion image, so the old plugin's copies remain in the Media Library. Check that no post uses them as a featured image before you delete any.

Leave the database tables that start with `actionscheduler_` alone. WooCommerce and other plugins share them.

## Troubleshooting

| Symptom | What to do |
| --- | --- |
| There are two copies of a post, one with a slug ending in `-2` | The page was synced before it could be matched. Move the copy **from Foldship** to the trash and **delete it permanently**, fix the match (step 5), and sync again. The trash alone is not enough, because Foldship remembers posts you trashed. |
| The preview says **New** for a post that exists | Compare the slug, post type, and parent. Then make sure **Take over posts with the same slug** is on and saved. |
| "Not taken over, because no revision would keep its text" in the log | Revisions are off for this post type. Check `WP_POST_REVISIONS` in `wp-config.php` and turn them on, at least for the migration. |
| Live posts turned into drafts | Their Notion status isn't one of the published values. Add it under **Fields → What the status means** and sync again. |
| Tags, categories, or excerpts disappeared | The matching property exists in Notion but is empty. Fill it in, or clear the field name under **Fields** before you restore the values in WordPress. |
| A block looks different than before | See [Supported Content](CONTENT_COMPATIBILITY.md) for how each block is rendered. |

Something not covered here? [Open an issue](https://github.com/Frank-Loong/Foldship/issues) and remove private titles and URLs from anything you paste.

---

<sub>Foldship is an independent open-source project and is not affiliated with WP connect, Notion Labs, Inc., or the WordPress Foundation.</sub>
