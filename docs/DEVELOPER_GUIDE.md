[Foldship](../README.md) · [User Guide](Wiki.md) · [Supported Content](CONTENT_COMPATIBILITY.md) · [Architecture](PROJECT_OVERVIEW.md) · **Developer Guide** · [中文](DEVELOPER_GUIDE-zh_CN.md)

# Developer Guide

See [Architecture & Design](PROJECT_OVERVIEW.md#codebase-layout) for how the codebase is organized. Base all work on the `develop` branch (`main` tracks published releases only).

## Prerequisites

- PHP 8.0+ with Composer
- Node.js 22.15+
- For WordPress end-to-end tests: MySQL or MariaDB, plus PHP extensions `curl`, `gd`, and `mysqli`
- For updating translation catalogs: GNU gettext

## Local setup

```bash
npm ci
composer install
```

## Static analysis and unit tests

```bash
npm run check
composer test && composer cs-check && composer analyze
```

`npm run check` runs Prettier, ESLint, TypeScript type-checking, and Vitest. The Composer scripts run PHPUnit, PHPCS (`WordPress-Extra`), and PHPStan (level 8 with WordPress stubs). CI runs all of these and requires zero findings.

## End-to-end tests on WordPress

`tests/e2e/run.sh` downloads WordPress, spins up disposable databases (`foldship_e2e_1` through `foldship_e2e_8`), starts the mock Notion server, and runs all scenarios in parallel in under a minute. **Those databases are dropped and recreated on every run**, so the MySQL user needs `CREATE`/`DROP` privileges.

```bash
FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=secret composer test:e2e
```

| Command | What it runs |
| --- | --- |
| `tests/e2e/run.sh "links between"` | Only scenarios matching the substring |
| `tests/e2e/run.sh --browser screenshots` | Playwright browser and accessibility checks, saving screenshots into an existing directory |
| `tests/e2e/run.sh --plugins` | Live integration tests against real ACF, Meta Box, Pods, All in One SEO, Polylang, WooCommerce, and MCP Adapter installed from WordPress.org |
| `tests/e2e/run.sh --packages` | Built ZIP verification: upgrades from the previous release, switching between GitHub and WordPress.org editions, and Plugin Check (run `npm run build` first; requires WP-CLI) |
| `tests/e2e/run.sh --live` | Sync test against a real Notion database (see below) |
| `tests/e2e/run.sh --demo images` | Regenerates English and Chinese documentation screenshots and demos (requires `ffmpeg` with SVT-AV1 and Internet access to capture live Notion pages) |
| `tests/e2e/run.sh --demo images <folder>` | Also saves the 28-second promo films as MP4 (16:9 and 9:16, English and Chinese) to that folder |
| `FOLDSHIP_WP_VERSION=6.0 tests/e2e/run.sh` | Runs the suite against a specific WordPress version (defaults to `latest`) |
| `UPDATE_SNAPSHOTS=1 composer test` | Updates converter HTML snapshots under `tests/snapshots` (review diffs carefully) |

WP-CLI scenarios run automatically when `wp` is on `PATH` or pointed to via `FOLDSHIP_WP_CLI`.

`tests/e2e/mock-notion.js` implements the mock Notion API and can inject latency, rate limits (`429`), and server failures to test outage recovery.

### Weekly live Notion check

`.github/workflows/weekly.yml` runs the full test suite every Monday against the latest WordPress release to catch upstream regressions early. If you add two repository secrets, it also runs a live sync test against Notion:

1. Create a Notion connection with **Read content** access to a test database containing a few sample pages.
2. In your GitHub repo, go to **Settings → Secrets and variables → Actions** and add `NOTION_TEST_TOKEN` (the API token) and `NOTION_TEST_DATABASE` (the database URL).

Because workflow logs are public, CI prints only block counts and types. To inspect full output locally:

```bash
NOTION_TEST_TOKEN=secret NOTION_TEST_DATABASE=url FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=secret tests/e2e/run.sh --live
```

## Hooks

| Filter | Signature & purpose |
| --- | --- |
| `foldship_content` | `( $content, $page, $blocks )` — Modify converted HTML or block markup before it is saved |
| `foldship_metadata` | `( $metadata, $page, $database_id )` — Modify mapped title, status, fields, etc. Status, excerpt, password, featured image, categories, and tags are written only if listed in `$metadata['managed']` |
| `foldship_load_math_assets` | `( true )` — Return `false` to skip loading KaTeX and Mermaid (e.g., if your theme already bundles them) |
| `foldship_highlight_code` | `( true )` — Return `false` to disable Prism syntax highlighting (e.g., if another plugin handles it) |
| `foldship_map_tiles` | `( $url )` — Override the map tile URL template (must include `{z}`, `{x}`, and `{y}`); return `''` to hide map tiles while keeping the place list |
| `foldship_use_external_featured_image` | `( false )` — Return `true` to store external featured image URLs in `_notion_featured_image_url` instead of downloading them |
| `foldship_image_width` | `( 1920, $attachment_id )` — Maximum image width in pixels when **Reduce the size of new images** is enabled; return `0` to skip resizing |
| `foldship_cover_image` | `( $make, $post_id )` — Control whether a post without a featured image gets an auto-generated title cover |
| `foldship_cover_color` | `( $color, $post_id )` — Background color for auto-generated covers (e.g., `#3651d4`); defaults to the block theme's accent color |
| `foldship_store_file` | `( '', $path, $attachment_id )` — Upload a new file to external storage (such as S3) and return its public `https://` URL. The local copy is removed afterward; `foldship_file_removed` fires when the attachment is deleted |
| `foldship_purge_cache` | `( true, $post_ids, $stats, $status, $trigger )` — Return `false` to disable automatic page cache purging after syncs |
| `foldship_nav_html` | `( $html, $root_id, $current_id, $atts )` — Customize the rendered HTML of the `[foldship_nav]` shortcode |
| `foldship_notification` | `( $message )` — Modify a chat notification payload (`event`, `site`, `text`, plus `posts` or `errors`) before sending; return an empty array to suppress it |

| Action | Signature & when it fires |
| --- | --- |
| `foldship_page_imported` | `( $post_id, $page, $metadata, $is_new )` — After a Notion page, its fields, and its media have been saved |
| `foldship_page_removed` | `( $post_id, $page_id )` — After a post is trashed or drafted because its Notion page was deleted |
| `foldship_file_removed` | `( $url, $attachment_id )` — Fired when an externally stored attachment is deleted from WordPress |
| `foldship_sync_finished` | `( $stats, $status, $trigger )` — After a sync job finishes |
| `foldship_cache_purged` | `( $post_ids, $urls )` — After automatic cache purging runs for changed posts |

`$page` is the raw Notion API page object. On large databases, incremental sync requests only the properties referenced in settings; as soon as a `foldship_metadata` filter is registered, Foldship fetches all properties instead. Because incremental sync skips unchanged pages, run `wp notion sync --full` once after adding a content or metadata filter.

## Abilities

`includes/framework/Abilities.php` registers `foldship/get-status`, `foldship/preview-sync`, `foldship/sync`, `foldship/publish-page`, and `foldship/check-page` via WordPress 6.9's Abilities API. Administrators can invoke them over REST with an application password:

```bash
curl -u "admin:application password" -H 'Content-Type: application/json' \
  -d '{"input":{"page":"https://www.notion.so/…"}}' \
  https://example.com/wp-json/wp-abilities/v1/abilities/foldship/publish-page/run
```

The read-only abilities (`get-status`, `preview-sync`, and `check-page`) accept `GET` requests. Installing MCP Adapter exposes all five to AI assistants.

## Remote page ingestion

When a WordPress server cannot reach Notion directly, an external worker can fetch and render pages and push them over REST using an administrator's application password. [foldship-engine](https://github.com/Frank-Loong/foldship-engine#wordpress) uses this endpoint, and it is open to custom integrations too:

| Request | Purpose |
| --- | --- |
| `GET /wp-json/foldship/v1/ingest` | Verify connectivity and return the installed plugin version |
| `POST /wp-json/foldship/v1/ingest` | Import or update a page: `{ "page": {…}, "html": "…", "parent": "…" }` |
| `DELETE /wp-json/foldship/v1/ingest/{id}` | Handle a Notion deletion using your configured deletion policy (`id` is the 32-character hex page ID) |

`page` is the raw Notion API page object (Foldship extracts title, status, fields, and taxonomies using your plugin settings). `html` is the rendered body, passed through the same KSES sanitization, media mirroring, and internal link rewriting as a direct sync. `parent` is the parent page's Notion ID when applicable.

Responses include `id`, `url` (empty until published), and `result` (`imported`, `updated`, `skipped`, or `deleted`). HTTP `409` indicates that the page belongs to a database synced directly by the plugin; HTTP `502` indicates a media download failure so the caller should retry the page.

## Frontend assets

TypeScript and SCSS sources live in `src/` and compile to `assets/dist/`. Compiled files are committed to the repo, so run `npm run build` before committing changes in `src/`. Use `npm run dev` to watch and rebuild on save.

`npm run build` also copies KaTeX and Mermaid into `assets/vendor/` from `node_modules` so `npm audit` tracks upstream vulnerabilities. When bumping either library, install an exact version and update the matching version constant in `includes/framework/Frontend.php` (used for CDN URLs):

```bash
npm install --save-dev --save-exact katex@<version>
```

Prism language grammars are configured in `src/frontend/components/languages.ts`.

## Translations

Source UI strings in PHP/TS are written in English. After editing or adding strings, run `bash scripts/i18n.sh`, translate the new entries in `languages/*.po`, and run the script again to recompile `.mo` files. See [languages/README.md](../languages/README.md) for details.

## Building release archives

```bash
npm run build && npm run build:verify
```

| Output in `build/` | Target |
| --- | --- |
| `foldship-<version>.zip` | GitHub Releases (full edition with GitHub updater, CDN toggle, and cURL connection sharing) |
| `wordpress-org/foldship.zip` | WordPress.org Plugin Directory |

`npm run build:verify` checks version consistency across all manifests, validates archive contents, confirms stripped rules for WordPress.org, and verifies byte-for-byte deterministic builds.

### WordPress.org edition

`scripts/build.js` generates the WordPress.org ZIP from the same source tree by stripping code that directory guidelines prohibit: `Updater.php`, the `Update URI` header, optional external CDN loading, and direct `curl_*` calls. Those GitHub-only blocks are delimited by `// github:start` and `// github:end`.

Both editions share the exact same database options and post metadata. If installed side by side in different folders, activating one automatically deactivates the other without touching synced data.

## Releasing a new version

1. Bump the version in `foldship.php` (plugin header and `FOLDSHIP_VERSION`), `package.json`, `package-lock.json`, and `readme.txt`, and add release notes to both `CHANGELOG.md` and `readme.txt`. Keep only the last two or three minor versions in `readme.txt`: WordPress.org may cut it after 10 KB, and `npm run build:verify` refuses more than 10,000 bytes.
2. Run `bash scripts/i18n.sh` and `npm run build`, verify everything passes, and commit.
3. Push the tag `v<version>`. `.github/workflows/release.yml` re-runs all checks and publishes the GitHub Release with checksums.

### Publishing to WordPress.org

For the initial submission, upload `build/wordpress-org/foldship.zip` at https://wordpress.org/plugins/developers/add/ using the account listed under `Contributors` in `readme.txt`. Once approved, WordPress.org provides an SVN repository. For each subsequent release, run from the parent directory of this repo:

```bash
svn checkout https://plugins.svn.wordpress.org/foldship foldship-svn
unzip -o Foldship/build/wordpress-org/foldship.zip -d <version> \
  && rsync -a --delete <version>/foldship/ foldship-svn/trunk/ \
  && rsync -a Foldship/.wordpress-org/ foldship-svn/assets/
cd foldship-svn \
  && svn add --force trunk assets \
  && svn status | sed -n 's/^! *//p' | xargs -r svn delete \
  && svn copy trunk tags/<version> \
  && svn commit -m "<version>"
```

Directory banners, icons, and screenshots live in `.wordpress-org/` and can be regenerated with `tests/e2e/run.sh --demo images`. The same command writes the sample posts in `demo/content`, which the live demo and the directory's **Live Preview** load through a WordPress Playground blueprint (`demo/blueprint.json`, `demo/blueprint-zh_CN.json`, and `.wordpress-org/blueprints/blueprint.json`). To show the preview button to everyone, set the preview to public under **Advanced** on the plugin page.
