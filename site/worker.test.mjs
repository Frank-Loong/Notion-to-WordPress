// @vitest-environment node
import { expect, test, vi } from 'vitest';
import worker, { channel, demos } from './worker.mjs';

const browser = { 'user-agent': 'Mozilla/5.0 (Macintosh) Safari/605.1.15' };

function visit(path, { method = 'GET', headers = browser, write = vi.fn() } = {}) {
  const env = { CLICKS: { writeDataPoint: write }, ASSETS: { fetch: () => new Response('page') } };
  return { write, response: worker.fetch(new Request(`https://foldship.test${path}`, { method, headers }), env) };
}

test.each([
  ['/demo', 'blueprint.json'],
  ['/demo/', 'blueprint.json'],
  ['/demo-zh?ref=v2ex', 'blueprint-zh_CN.json'],
])('%s redirects to the playground', (path, blueprint) => {
  const { response } = visit(path);
  expect(response.status).toBe(302);
  expect(response.headers.get('location')).toMatch(new RegExp(`^https://playground\\.wordpress\\.net/\\?blueprint-url=.*/demo/${blueprint}$`));
  expect(response.headers.get('cache-control')).toBe('no-store');
});

test('counts the channel, the kind of visitor and the referring site', () => {
  const { write } = visit('/demo?ref=HN', { headers: { ...browser, referer: 'https://news.ycombinator.com/item?id=1' } });
  expect(write).toHaveBeenCalledExactlyOnceWith({ indexes: ['/demo'], blobs: ['/demo', 'hn', 'person', 'news.ycombinator.com', ''] });
});

test('tells link previews from people, and does not count HEAD', () => {
  expect(visit('/demo?ref=x', { headers: { 'user-agent': 'Twitterbot/1.0' } }).write.mock.calls[0][0].blobs[2]).toBe('bot');
  expect(visit('/demo', { headers: {} }).write.mock.calls[0][0].blobs[2]).toBe('bot');
  expect(visit('/demo', { method: 'HEAD' }).write).not.toHaveBeenCalled();
});

test('redirects even when counting fails', () => {
  vi.spyOn(console, 'error').mockImplementation(() => {});
  const write = () => {
    throw new Error('no dataset');
  };
  expect(visit('/demo', { write }).response.headers.get('location')).toBe(demos['/demo']);
});

test('leaves every other path to the files', async () => {
  const { response, write } = visit('/constructor');
  expect(await response.text()).toBe('page');
  expect(write).not.toHaveBeenCalled();
});

test('accepts only plain channel names', () => {
  expect([null, '', 'reddit-wp', 'a b', '<script>', 'x'.repeat(33)].map(channel)).toEqual(['none', 'none', 'reddit-wp', 'invalid', 'invalid', 'invalid']);
});
