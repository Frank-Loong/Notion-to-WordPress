# The website

The landing page in English (`/`) and Chinese (`/zh`), and the short links `/demo` and `/demo-zh` to the live demos. It runs as one Cloudflare Worker with static files, and is not part of the plugin.

| File | What it holds |
| --- | --- |
| `text.mjs` | The words, in both languages |
| `build.mjs` | The page itself; writes `build/site` |
| `worker.mjs` | The short links and the click count |
| `stats.mjs` | Prints the clicks by channel |
| `assets/` | First frames of the films in `images/`, and [Inter](https://github.com/rsms/inter) Bold ([OFL 1.1](https://openfontlicense.org)) |

```bash
npm run site                              # Build, without an address: search engines are told to stay away
npx wrangler dev -c site/wrangler.jsonc   # http://localhost:8787, with the short links

SITE_ORIGIN=https://example.com npm run site
npx wrangler deploy -c site/wrangler.jsonc --domain example.com
```

`SITE_ANALYTICS` takes the token of a Cloudflare Web Analytics site and adds its script, which sets no cookies.

## Channels

Add `?ref=` to a link to see where its clicks come from: `/demo?ref=hn`, `/demo-zh?ref=v2ex`. A link to the page itself works too: `/?ref=hn` hands `hn` on to the demo buttons. Names may hold letters, digits, `-` and `_`. Clicks without a name count as `none`, and the page's own buttons as `home`.

`node site/stats.mjs 30` prints the last 30 days. Cloudflare keeps the clicks for three months. They are clicks, not people, and link previews are listed apart as `bot`.
