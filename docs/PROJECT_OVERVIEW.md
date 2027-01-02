[Foldship](../README.md) · [User Guide](Wiki.md) · [Supported Content](CONTENT_COMPATIBILITY.md) · **Architecture** · [Developer Guide](DEVELOPER_GUIDE.md) · [中文](PROJECT_OVERVIEW-zh_CN.md)

# Architecture & Design

A concise look under the hood at how Foldship syncs Notion content into WordPress safely, predictably, and without external services.

## Design goals

- **Single source of truth**: Notion owns the content. Syncs update the post body and any mapped fields in WordPress while leaving comments and unmapped fields alone.
- **High-fidelity rendering**: Formulas, chemistry, Mermaid diagrams, all 10 inline database views, nested blocks, and subpage hierarchies render faithfully on your own site.
- **Local media durability**: Files uploaded to Notion are mirrored into the WordPress Media Library (deduplicated by stable URL hash); external images stay external unless you opt to mirror them. Posts without a featured image can optionally get a server-rendered 1200×630 title cover, and uploads can be compressed to WebP or offloaded to Cloudflare R2.
- **Flexible triggers**: Incremental cron sync every 10 minutes by default, on-demand manual/WP-CLI sync, or near-instant updates via Notion webhooks.
- **Zero accidental data loss**: A post is trashed only when Notion explicitly confirms the source page is in the trash.

### Deliberate non-goals

- **Two-way sync**: When both Notion and WordPress can mutate the same prose, conflicts and overwritten edits are inevitable. The only optional write back to Notion is storing a published post's permalink.
- **Mandatory SaaS relays**: Your WordPress server talks straight to `api.notion.com`. No third-party account, hosted proxy, or recurring subscription. (Optional self-hosted companions — [foldship-edge](https://github.com/Frank-Loong/foldship-edge) on Cloudflare Workers and [foldship-engine](https://github.com/Frank-Loong/foldship-engine) as a standalone Go binary — stay completely separate and under your own control.)
- **Freemium gating**: Every feature lives in the same open-source codebase.

## Reliability guarantees

| Failure mode | How Foldship handles it |
| --- | --- |
| Notion rate limits (`429`) or transient `5xx` errors | Honors `Retry-After` with exponential backoff and automatically halves request concurrency on rate limits. Live posts remain untouched on failure. |
| PHP execution timeouts or memory crashes | Jobs run in short, checkpointed steps persisted after each page. The next browser poll, cron run, or webhook resumes where the previous one stopped. A page that repeatedly crashes PHP is skipped, recorded, and retried only on its next edit or a full sync. |
| Concurrent sync triggers | An atomic compare-and-swap lock (`Sync_Lock`) in `wp_options` ensures only one sync runs at a time, preventing duplicate posts. |
| Edits made while a sync is in progress | Each sync records its start timestamp (with a 2-minute safety overlap) so concurrent edits are picked up on the next run. |
| Partial or truncated block reads | Block trees are fetched completely before conversion. If any request fails, incomplete HTML is never written to WordPress. |
| Pages vanishing from a database query | Missing pages are verified individually via `GET /v1/pages/{id}` and acted on only when Notion explicitly returns `in_trash: true` or `archived: true`. Revoked access (`404`/`403`) never deletes posts. |
| Expiring Notion file URLs | Uploaded media is stored permanently in the Media Library (or R2 when configured). Failed downloads keep the page's fingerprint unset so later syncs retry (up to 3 attempts). |
| Forged webhook requests | Endpoints require a random secret path token plus HMAC-SHA256 signature verification (and optional IP allowlisting). Even a valid notification only triggers a fresh read from Notion using your API token; it never writes untrusted payload content. |

## Codebase layout

```text
Notion API ◀── API (retries, rate-limit backoff, concurrent batches, pagination)
                  │
Sync_Manager ── Import_Coordinator ── Integrator ──▶ WordPress
(job, lock,     (change detection,    (posts, terms,
 checkpoints)    queue & deletion)     media & links)
                  │
   Content_Converter · Database_Renderer · Metadata_Extractor · Attachment_Processor
         (blocks, inline database views, property mapping, local media)
                  │
            Cache_Purger (automatic invalidation for major caching plugins)
```

| Directory | Responsibility |
| --- | --- |
| `includes/services` | Notion API client, block-to-HTML/Gutenberg converter, inline database view renderers, property extraction, media processor & WebP/cover generator, sync job manager |
| `includes/handlers` | Import orchestration, post/field/SEO/language writers (ACF, Meta Box, Pods, JetEngine fields; WooCommerce products), webhook receiver, remote ingest endpoint, permalink write-back, automatic cache purging, chat notifications |
| `includes/framework` | Bootstrap, activation/uninstall/cron setup, conditional frontend asset loader, `[foldship_nav]` and `[foldship_database]` shortcodes, WordPress 6.9 Abilities API for AI assistants, 301 redirect tracker, WP-CLI commands, GitHub updater, PSR-4 autoloader |
| `includes/core`, `includes/utils` | Settings schema, rich-text/link resolver, KSES & SSRF security guards, rolling logs, atomic sync lock, concurrent HTTP transport, optional `postmeta` index |
| `admin`, `src` | Admin settings app, post list/editor/toolbar actions, Site Health diagnostics; TypeScript and SCSS sources |

Foldship has **zero runtime Composer dependencies** and creates **no custom database tables**.

## Test architecture

| Suite | What it verifies |
| --- | --- |
| `tests/unit` | Block conversion snapshots, property extraction, incremental fingerprinting, deletion evidence, cache purging, `[foldship_nav]` tree rendering, settings validation, and 24-language translation completeness |
| `tests/e2e/scenarios` | Full integration tests on real WordPress + MySQL against a programmable mock Notion server (`mock-notion.js`): data integrity, incremental sync, deletions, crash/outage recovery, media, page hierarchies, SEO/ACF/Polylang, hooks, WP-CLI, upgrades, multisite, and clean uninstall |
| `tests/e2e/browser.js` | Real Chromium checks (Playwright + axe-core) covering rendered posts, formulas, Mermaid diagrams, all database views, mobile viewports, light/dark themes, contrast, and LTR/RTL admin screens |

CI validates every push and PR across PHP 8.0–8.5 and both the oldest supported WordPress (6.0) and the latest release.

## Known limitations

- **Simulated API in PR CI**: Standard automated tests run against a mock Notion server. A live Notion database is synced before releases and via the [weekly workflow](DEVELOPER_GUIDE.md#weekly-live-notion-check) once repository secrets are configured.
- **Subpage change detection**: Notion's API does not surface child-page edits in database queries, so scheduled syncs poll up to 100 subpages per run on a rotating schedule. Enabling webhooks delivers subpage updates right away.
- **Forms**: Notion form views render a link button that opens the form on Notion.
- **Map pins**: Only Notion `place` properties with latitude/longitude coordinates (selected from Notion's location picker) appear as map pins.
- **One-way sync**: Edits made directly in WordPress are not synced back to Notion.
- **WPML testing**: Polylang is tested end-to-end against the real plugin; because WPML is commercial, integration is verified against its documented hooks.
- **Multisite**: Each subsite configures its own Notion connection and settings independently; there is no network-wide settings screen.
