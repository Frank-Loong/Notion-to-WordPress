#!/usr/bin/env node
/**
 * Print the demo clicks by channel: node site/stats.mjs [days]
 *
 * Needs CLOUDFLARE_ACCOUNT_ID, and CLOUDFLARE_API_TOKEN with "Account Analytics: Read".
 */
const days = Number(process.argv[2] ?? 30);
const { CLOUDFLARE_ACCOUNT_ID: account, CLOUDFLARE_API_TOKEN: token } = process.env;
if (!account || !token || !Number.isInteger(days) || days < 1) {
  console.error('Usage: CLOUDFLARE_ACCOUNT_ID=… CLOUDFLARE_API_TOKEN=… node site/stats.mjs [days]');
  process.exit(1);
}

const response = await fetch(`https://api.cloudflare.com/client/v4/accounts/${account}/analytics_engine/sql`, {
  method: 'POST',
  headers: { authorization: `Bearer ${token}` },
  body: `SELECT blob1 AS link, blob2 AS channel, blob3 AS visitor, SUM(_sample_interval) AS clicks
    FROM foldship_demo WHERE timestamp > NOW() - INTERVAL '${days}' DAY
    GROUP BY link, channel, visitor ORDER BY clicks DESC`,
});
if (!response.ok) {
  console.error(`${response.status} ${await response.text()}`);
  process.exit(1);
}
console.table((await response.json()).data);
