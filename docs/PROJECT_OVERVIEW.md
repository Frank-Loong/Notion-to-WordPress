[Foldship](../README.md) · [User guide](Wiki.md) · [Supported content](CONTENT_COMPATIBILITY.md) · **How it works** · [Developer guide](DEVELOPER_GUIDE.md) · [中文](PROJECT_OVERVIEW-zh_CN.md)

# How it works

Foldship publishes Notion pages as WordPress posts and keeps them in sync. This page is for people who want to know what happens inside.

## Goals

- Notion is the only source of content. A sync replaces the content that it manages in WordPress.
- The content is complete and accurate, including formulas, diagrams, inline databases and subpages.
- Images and files uploaded to Notion are stored on your own site. Images from other websites stay where they are.
- Syncs run every 10 minutes by default, on demand, or through a webhook.
- A post is removed only when its source is known to be deleted.

Some things are left out on purpose:

- **Sync in both directions.** When both sides can change, one of them loses its edits sooner or later. The only thing that can be written to Notion is the address of a post.
- **A service in between.** Your server talks to Notion directly.
- **A paid edition.** Everything is in the plugin.

## How it keeps these promises

| What can go wrong | What happens |
| --- | --- |
| Rate limits or temporary errors of Notion | Waits as long as Notion asks and tries again. If that fails, the published content stays and the next sync continues |
| The process times out or crashes | A sync works in short steps and stores its progress, so the next request continues. A page that crashes repeatedly is skipped and reported |
| Several syncs are triggered at once | A lock in the database allows one at a time, so there are no duplicate posts |
| Edits during a sync | The start time is recorded, and the next sync checks pages edited since then again |
| Incomplete reads | If any part of a page cannot be read, incomplete content is never saved |
| A page disappears from the database | It is read individually, and only acted upon when Notion explicitly reports it as trashed |
| Links to files expire | Files are stored in the media library. Failed downloads are repeated by later syncs |
| Forged webhooks | The secret address and signature are checked. Even a forged notification could only trigger a read, not change content |

## Structure

```
Notion API ← API (retries, rate limits, concurrency, pagination)
                │
Sync_Manager ── Import_Coordinator ── Integrator → WordPress
(job, lock,      (which pages to       (posts, terms, images)
 progress)        import)
                │
       Content_Converter, Database_Renderer, Metadata_Extractor, Attachment_Processor
                (blocks, inline databases and their views, fields, files)
```

| Folder | Content |
| --- | --- |
| `includes/services` | Notion API, content conversion, files, and the sync job |
| `includes/handlers` | Importing pages, writing posts, fields and languages to WordPress, webhook |
| `includes/framework` | Start, installation and upgrades, front-end assets, WP-CLI, autoloading |
| `includes/core`, `includes/utils` | Settings, text, security, logs, lock, concurrent requests |
| `admin`, `src` | Settings app, post list and Site Health; TypeScript and SCSS |

The plugin has no Composer dependencies at runtime and creates no database tables.

## Tests

| Tests | Coverage |
| --- | --- |
| `tests/unit` | Conversion, fields, change detection, evidence for deletion, and settings |
| `tests/e2e/scenarios` | Real WordPress and MySQL with a simulated Notion API: completeness, incremental syncs, deletion, recovery, media, hierarchy, fields, languages, hooks, WP-CLI, updates and uninstalling |
| `tests/e2e/browser.js` | Posts, settings, post list and editor in a browser: formulas, diagrams, all views, phone width, dark theme, contrast, languages from left to right and from right to left |

CI runs them on the oldest supported versions (WordPress 6.0, PHP 8.0) and on the latest WordPress.

## Known limitations

- The automated tests use a simulated Notion API. Before a release, and every week if [set up](DEVELOPER_GUIDE.md#weekly-check-with-the-real-notion), a database of the real Notion is synced as well.
- Notion does not report changes of subpages by itself. The scheduled sync checks up to 100 of them per run; with the webhook they follow quickly.
- Forms are filled in on the website of Notion.
- In a map, places need coordinates, which Notion adds when a place is chosen from its suggestions.
- Syncs go one way: edits in WordPress do not appear in Notion.
- Languages are tested with the real Polylang. WPML is not free, so only the hooks it documents are tested.
- In a multisite network, every site has its own settings. There are no settings for the whole network.
