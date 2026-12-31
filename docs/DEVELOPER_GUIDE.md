[Foldship](../README.md) · [User guide](Wiki.md) · [Supported content](CONTENT_COMPATIBILITY.md) · [How it works](PROJECT_OVERVIEW.md) · **Developer guide** · [中文](DEVELOPER_GUIDE-zh_CN.md)

# Developer guide

[How it works](PROJECT_OVERVIEW.md#structure) explains the structure of the code. Work on the branch `develop`; `main`
only has what is published.

## Requirements

- PHP 8.0 or later with Composer
- Node.js 22.15 or later
- For the tests in WordPress: MySQL or MariaDB, and `curl`, `gd` and `mysqli` for PHP
- For changed texts: GNU gettext

## Setup

```bash
npm ci
composer install
```

## Checks

```bash
npm run check
```

```bash
composer test && composer cs-check && composer analyze
```

`npm run check` runs Prettier, ESLint, TypeScript and Vitest. The Composer scripts run PHPUnit, PHPCS (WordPress-Extra
coding standards) and PHPStan (level 8, with the WordPress stubs). CI runs all of them, and accepts no findings.

## Tests in WordPress

`tests/e2e/run.sh` downloads WordPress, creates databases named `foldship_e2e_1` to `foldship_e2e_8`, starts a simulated Notion
API, and runs all scenarios in parallel in less than a minute. It **deletes these databases on every run**; the user
needs permission to create them.

```bash
FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=secret composer test:e2e
```

| Command | Purpose |
| --- | --- |
| `tests/e2e/run.sh "links between"` | Only the scenarios whose name contains the text |
| `tests/e2e/run.sh --browser screenshots` | Browser checks (needs Playwright), with screenshots in this existing folder |
| `tests/e2e/run.sh --acf` | Fields with the real Advanced Custom Fields from WordPress.org |
| `tests/e2e/run.sh --packages` | The built archives: update from version 2.1, switching between the editions, and the official Plugin Check. Run `npm run build` first; needs WP-CLI |
| `tests/e2e/run.sh --live` | One database of the real Notion, see below |
| `tests/e2e/run.sh --demo images` | Take the pictures of the documentation again, in both languages (needs ffmpeg) |
| `FOLDSHIP_WP_VERSION=6.0 tests/e2e/run.sh` | Another version of WordPress; the default is the latest |
| `UPDATE_SNAPSHOTS=1 composer test` | Accept a changed output of the converter in `tests/snapshots`. Review the difference |

The commands are only tested if WP-CLI is installed as `wp`, or named in `FOLDSHIP_WP_CLI`.

`tests/e2e/mock-notion.js` is the simulated API. It can also delay, limit and fail requests, which is how the scenarios
for outages work.

### Weekly check with the real Notion

Every Monday, `.github/workflows/weekly.yml` repeats all checks with the newest WordPress, and syncs a database of the
real Notion twice. This way, a change of Notion or WordPress is noticed although the code is the same; GitHub sends an
e-mail when something fails. It needs a database with a few pages that nobody edits while the check runs:

1. Create an internal integration in Notion that may only **read content**, and connect the database to it.
2. In the repository on GitHub, open **Settings > Secrets and variables > Actions**, and add the secrets
   `NOTION_TEST_TOKEN` (the integration's secret) and `NOTION_TEST_DATABASE` (the link to the database).
3. Start **Actions > Weekly check > Run workflow** once to see that it works.

The output on GitHub is public, so it only contains counts and kinds of blocks, never titles or content. For details, run
the same check on your computer:

```bash
NOTION_TEST_TOKEN=secret NOTION_TEST_DATABASE=link FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=secret tests/e2e/run.sh --live
```

## Hooks

| Filter | Purpose |
| --- | --- |
| `foldship_content` `( $content, $page, $blocks )` | Change the HTML or blocks of a page before they are saved |
| `foldship_metadata` `( $metadata, $page, $database_id )` | Change title, status, fields and so on. Status, excerpt, password, featured image, categories and tags are only stored if `$metadata['managed']` names them |
| `foldship_load_math_assets` `( true )` | Return `false` to not load KaTeX and Mermaid, for example because your theme provides them |
| `foldship_highlight_code` `( true )` | Return `false` to leave source code as plain text, for example because another plugin highlights it |
| `foldship_map_tiles` `( $address )` | Use other tiles for maps. The address contains `{z}`, `{x}` and `{y}` |
| `foldship_use_external_featured_image` `( false )` | Return `true` to only store the address of featured images on other websites (custom field `_notion_featured_image_url`) |

| Action | When |
| --- | --- |
| `foldship_page_imported` `( $post_id, $page, $metadata, $is_new )` | A page has been imported completely, with its fields and images |
| `foldship_page_removed` `( $post_id, $page_id )` | A post has been removed because its page was deleted |
| `foldship_sync_finished` `( $stats, $status, $trigger )` | A sync has ended, for example to clear a cache |

`$page` is the answer of the Notion API. Unchanged pages are not imported again after you add a filter; run
`wp notion sync --full` once.

## Front end

The sources are in `src`, the compiled files in `assets/dist`. The latter are committed, so run `npm run build` before you
commit a change in `src`. `npm run dev` compiles after every change.

KaTeX and Mermaid in `assets/vendor` are copied from npm by the same command, so `npm audit` reports known problems in
them. To update one, install the exact version and enter it in `includes/framework/Frontend.php`, for sites that use a CDN:

```bash
npm install --save-dev --save-exact katex@<version>
```

`src/frontend/components/languages.ts` lists the languages that Prism highlights.

## Translations

The texts in the code are English. After changing one, run the script, translate the new entries in
`languages/foldship-zh_CN.po`, and run it again:

```bash
bash scripts/i18n.sh
```

## Build the ZIPs

```bash
npm run build && npm run build:verify
```

| File in `build` | For |
| --- | --- |
| `foldship-<version>.zip` | The releases on GitHub |
| `notion-to-wordpress-<version>.zip` | The same, for updates of sites with version 2.1 or older, see below |
| `wordpress-org/foldship.zip` | The plugin directory of WordPress.org |

The check compares all version numbers and the content of the archives, and makes sure that packing the same files again
gives the same archives.

### The edition for WordPress.org

`scripts/build.js` makes it from the same files, without what the directory does not accept: `Updater.php` and the
`Update URI` header, because WordPress.org delivers the updates, scripts from a CDN, and cURL functions. That code stands
between `// github:start` and `// github:end`.

Both editions use the same settings and posts. If they are installed in different folders, activating one switches the
other off, and deleting one keeps the data.

### The former name

The plugin was called Notion-to-WordPress until version 2.0, and its files until version 2.1. `includes/framework/Former_Name.php` renames the stored data
of these sites once, and keeps their webhook address and the former names of the hooks working.

WordPress switches a plugin off when its main file is gone. So `notion-to-wordpress-<version>.zip` has the former folder,
and a file that points WordPress to `foldship.php`. Versions up to 2.1 only accept downloads from the former address of the
repository, so their users upload this archive once by hand. From then on, the site finds updates under this name by
itself, which is why every release needs the archive.

## Release

1. Update the version in the plugin header and constant in `foldship.php`, in `package.json`,
   `package-lock.json` and `readme.txt`, and describe the changes in `readme.txt`.
2. Run `bash scripts/i18n.sh` and `npm run build`, and commit the result.
3. Push the tag `v<version>`. The release workflow repeats the checks and creates a GitHub release; a failed check stops it.

### Publish on WordPress.org

The first time, upload `build/wordpress-org/foldship.zip` at https://wordpress.org/plugins/developers/add/ with the
account named under `Contributors` in `readme.txt`. People review it, which can take some weeks. After the approval,
WordPress.org provides a Subversion repository. For every version, from a folder next to this one:

```bash
svn checkout https://plugins.svn.wordpress.org/foldship foldship-svn
```

```bash
unzip -o Foldship/build/wordpress-org/foldship.zip -d <version> && rsync -a --delete <version>/foldship/ foldship-svn/trunk/ && rsync -a Foldship/.wordpress-org/ foldship-svn/assets/
```

```bash
cd foldship-svn && svn add --force trunk assets && svn status | sed -n 's/^! *//p' | xargs -r svn delete && svn copy trunk tags/<version> && svn commit -m "<version>"
```

The pictures of the directory page are in `.wordpress-org`; `tests/e2e/run.sh --demo images` takes them again.
