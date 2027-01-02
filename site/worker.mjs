/**
 * Redirects the short demo links and counts where each click came from.
 *
 * Cloudflare Web Analytics sees neither redirects nor query strings, so the clicks go to
 * Workers Analytics Engine: no cookies, no IP addresses, kept for three months.
 */
const playground = file =>
  `https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/${file}`;

export const demos = {
  '/demo': playground('blueprint.json'),
  '/demo-zh': playground('blueprint-zh_CN.json'),
};

const bots = /bot|crawl|spider|slurp|preview|embed|facebookexternalhit|whatsapp|curl|wget|python|headless|http-?client|^$/i;

/** @return {string} A channel name that is safe to group by. */
export function channel(ref) {
  if (!ref) {
    return 'none';
  }
  const name = ref.toLowerCase();
  return /^[a-z0-9_-]{1,32}$/.test(name) ? name : 'invalid';
}

function referrer(request) {
  try {
    return new URL(request.headers.get('referer')).hostname;
  } catch {
    return '';
  }
}

export default {
  /** @param {Request} request */
  fetch(request, env) {
    const url = new URL(request.url);
    const path = url.pathname.replace(/\/$/, '');
    if (!Object.hasOwn(demos, path)) {
      return env.ASSETS.fetch(request);
    }
    if (request.method === 'GET') {
      try {
        const visitor = bots.test(request.headers.get('user-agent') ?? '') ? 'bot' : 'person';
        env.CLICKS.writeDataPoint({
          indexes: [path],
          blobs: [path, channel(url.searchParams.get('ref')), visitor, referrer(request), request.cf?.country ?? ''],
        });
      } catch (error) {
        // Somebody who wants to see the demo sees it, counted or not.
        console.error(error);
      }
    }
    return new Response(null, { status: 302, headers: { location: demos[path], 'cache-control': 'no-store' } });
  },
};
