// @vitest-environment node
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from 'vitest';
import { pages } from './text.mjs';

const root = path.resolve(import.meta.dirname, '..');
const out = path.join(root, 'build/site');

const plain = html =>
  html
    .replace(/<[^>]+>/g, '')
    .replaceAll('&amp;', '&')
    .trim();

const readmeRows = file => {
  const lines = fs.readFileSync(path.join(root, file), 'utf8').split('\n');
  const start = lines.findIndex(line => line.startsWith('| Feature |') || line.startsWith('| 能力 |'));
  const rows = [];
  for (let i = start; i < lines.length && lines[i].startsWith('|'); i++) {
    if (i === start + 1) continue; // separator row
    rows.push(
      lines[i]
        .slice(1, -1)
        .split('|')
        .map(cell => cell.replace(/\[([^\]]+)\]\([^)]+\)/g, '$1').replace(/\*\*/g, '').trim())
    );
  }
  return rows;
};

test('site builds with valid production asset links and metadata', () => {
  execFileSync(process.execPath, [path.join(root, 'site/build.mjs')], { cwd: root });

  for (const file of ['index.html', 'zh.html', '404.html', 'robots.txt', 'sitemap.xml', '_headers']) {
    expect(fs.existsSync(path.join(out, file)), `${file} should exist`).toBe(true);
  }

  for (const file of ['index.html', 'zh.html']) {
    const html = fs.readFileSync(path.join(out, file), 'utf8');
    expect(html).toContain('<link rel="canonical" href="https://foldship.frankloong.com');
    expect(html).toContain('property="og:image" content="https://foldship.frankloong.com/assets/social.png"');
    expect(html).not.toMatch(/(?:src|href|data-film)="assets\//);

    const refs = [...html.matchAll(/\/assets\/([A-Za-z0-9._-]+)/g)].map(match => match[1]);
    expect(refs.length).toBeGreaterThan(5);
    for (const asset of refs) {
      expect(fs.existsSync(path.join(out, 'assets', asset)), `${asset} referenced in ${file} must exist`).toBe(true);
    }
  }
});

test.each([
  ['en', 'README.md'],
  ['zh', 'README-zh_CN.md'],
])('%s comparison table matches %s', (locale, file) => {
  const siteRows = pages[locale].compare.map(row => row.map(plain));
  expect(siteRows).toEqual(readmeRows(file));
});
