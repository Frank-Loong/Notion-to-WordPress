#!/usr/bin/env node
/**
 * Browser checks: the published page and the settings page, as people see them.
 *
 *   NTWP_TEST_WP_ROOT=/path/to/disposable/wp NTWP_TEST_BASE_URL=http://127.0.0.1:8099 \
 *     node tests/e2e/browser.js [folder for screenshots]
 *
 * "tests/e2e/run.sh --browser [folder]" prepares all of this.
 *
 * Needs Playwright, the mock server, and an administrator "admin" / "admin"
 * (or NTWP_TEST_USER and NTWP_TEST_PASSWORD).
 */
'use strict';

const { execFileSync } = require('child_process');
const path = require('path');
const { chromium } = require('playwright');

const shots = process.argv[2];
let total = 0;
let failed = 0;
const check = (name, ok, detail = '') => {
  total += 1;
  if (!ok) failed += 1;
  console.log(`  ${ok ? 'PASS' : 'FAIL'} ${name}${ok || detail === '' ? '' : `  → ${detail}`}`);
};
const screenshot = (page, name) =>
  shots && page.screenshot({ path: path.join(shots, `${name}.png`), fullPage: true });

/** Wait until formulas and diagrams are drawn, and images below the fold are loaded. */
async function settle(page) {
  await page.waitForFunction(
    () =>
      [...document.querySelectorAll('.notion-equation, pre.mermaid')].every(
        node => node.dataset.rendered === 'true'
      ),
    null,
    { timeout: 20000 }
  );
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 600) {
      window.scrollTo(0, y);
      await new Promise(resolve => setTimeout(resolve, 40));
    }
    window.scrollTo(0, 0);
  });
  await page.waitForTimeout(200);
}

async function publishedPage(browser, urls) {
  for (const [name, options, style] of [
    ['desktop', { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 }, ''],
    ['phone', { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 }, ''],
    [
      'dark',
      { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 },
      'body{--wp--preset--color--base:#14161a;--wp--preset--color--contrast:#e8e6e3;--wp--preset--color--contrast-2:#b9b6b0;--wp--preset--color--secondary:#b9b6b0}',
    ],
  ]) {
    console.log(`\npublished page: ${name}`);
    const page = await browser.newPage(options);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    // The video player is the only thing from another site.
    await page.route(/youtube/, route =>
      route.fulfill({ contentType: 'text/html', body: '<body style="background:#222">' })
    );
    if (style) {
      await page.route(urls.page, async route => {
        const original = await route.fetch();
        const body = (await original.text()).replace('</head>', `<style>${style}</style></head>`);
        await route.fulfill({ response: original, body });
      });
    }
    const response = await page.goto(urls.page, { waitUntil: 'load' });
    check('page opens', response.status() === 200, response.status());
    await settle(page);
    const seen = await page.evaluate(() => {
      const count = selector => document.querySelectorAll(selector).length;
      const contrast = element => {
        const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        const paint = color => {
          context.fillStyle = color;
          context.fillRect(0, 0, 1, 1);
        };
        const luminance = () =>
          [...context.getImageData(0, 0, 1, 1).data].slice(0, 3)
            .map(value => value / 255)
            .map(value => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4))
            .reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
        const layers = [];
        for (let node = element; node; node = node.parentElement) layers.unshift(getComputedStyle(node).backgroundColor);
        paint('#fff');
        layers.forEach(paint);
        const background = luminance();
        paint(getComputedStyle(element).color);
        const text = luminance();
        return (Math.max(text, background) + 0.05) / (Math.min(text, background) + 0.05);
      };
      const texts = [...document.querySelectorAll('[class*=notion-] , [class*=notion-] *')].filter(
        node =>
          !node.closest('.katex, svg, .notion-to-do-list') &&
          node.offsetParent &&
          [...node.childNodes].some(child => child.nodeType === 3 && child.textContent.trim())
      );
      return {
        dark: contrast(document.querySelector('p.notion-block')) > 4.5 && /^rgb\(2\d\d/.test(getComputedStyle(document.body).color),
        wider: [...document.querySelectorAll('.entry-content > .notion-block')].filter(node => Math.abs(node.getBoundingClientRect().width - document.querySelector('p.notion-block').getBoundingClientRect().width) > 1).map(node => node.className),
        formulas: count('.notion-equation .katex'),
        formulaErrors: count('.katex-error'),
        diagrams: count('pre.mermaid svg'),
        lineBrightness: Math.max(...getComputedStyle(document.querySelector('pre.mermaid .flowchart-link')).stroke.match(/\d+/g)),
        rows: ['.notion-database-table tbody tr', '.notion-gallery-item', '.notion-board-item', '.notion-database-list-items li'].map(count),
        boardColumns: [...document.querySelectorAll('.notion-board-header h5')].map(node => node.textContent),
        hidden: document.body.textContent.includes('HIDDEN_SENTINEL'),
        brokenImages: [...document.images].filter(image => image.src && image.naturalWidth === 0).map(image => image.src),
        expiring: document.documentElement.innerHTML.includes('X-Amz'),
        card: document.querySelector('.notion-bookmark')?.textContent.includes('网页卡片标题'),
        overflow: document.documentElement.scrollWidth - window.innerWidth,
        columnTops: [...document.querySelectorAll('.notion-column')].map(node => Math.round(node.getBoundingClientRect().top)),
        foreign: [...new Set(performance.getEntriesByType('resource').map(entry => new URL(entry.name).origin))].filter(origin => origin !== location.origin),
        unreadable: texts.map(node => [contrast(node), node.className || node.tagName, node.textContent.trim().slice(0, 20)]).filter(([ratio]) => ratio < 4.5),
      };
    });
    check('the theme is applied', seen.dark === (name === 'dark'), seen.dark);
    check('formulas are drawn', seen.formulas === 4 && seen.formulaErrors === 0, JSON.stringify([seen.formulas, seen.formulaErrors]));
    check('diagram is drawn', seen.diagrams === 1, seen.diagrams);
    check('diagram lines stand out from the page', seen.lineBrightness > 128 === (name === 'dark'), seen.lineBrightness);
    check('four database views show every row', seen.rows.every(rows => rows === 4), JSON.stringify(seen.rows));
    check('board is grouped by status', seen.boardColumns.join() === '进行中,已完成', seen.boardColumns.join());
    check('hidden properties stay hidden', !seen.hidden);
    check('images are stored locally and load', seen.brokenImages.length === 0 && !seen.expiring, seen.brokenImages.join());
    check('bookmark shows the title of the website', seen.card);
    check('no horizontal scrolling', seen.overflow <= 0, seen.overflow);
    check('blocks are as wide as the text', seen.wider.length === 0, seen.wider.join(' | '));
    check('columns fit the screen', (seen.columnTops[0] === seen.columnTops[1]) === (name !== 'phone'), seen.columnTops.join());
    // Avatars of authors and comments come from WordPress itself.
    check('visitors contact no other site', seen.foreign.every(origin => /youtube|gravatar/.test(origin)), seen.foreign.join());
    check('text has enough contrast (4.5:1)', seen.unreadable.length === 0, JSON.stringify(seen.unreadable.slice(0, 6)));
    check('no script errors', errors.length === 0, errors.join(' | '));
    await screenshot(page, `page-${name}`);

    if (name === 'desktop') {
      await page.click('.notion-table-of-contents a >> text=数据库视图');
      const top = await page.evaluate(() => document.querySelector(':target')?.getBoundingClientRect().top);
      check('table of contents leads to the heading', top >= 0 && top < 300, top);
      await page.click('.notion-child-page a');
      await page.waitForLoadState();
      check('child page opens on this site', page.url().startsWith(new URL(urls.page).origin) && (await page.textContent('body')).includes('子页面独立发布'), page.url());
      await screenshot(page, 'page-child');
      await page.click('.notion-breadcrumb a >> text=我的知识库');
      await page.waitForLoadState();
      check('breadcrumb leads back', (await page.title()).includes('我的知识库'), await page.title());
    }
    await page.close();
  }
}

async function settingsPage(browser, urls) {
  console.log('\nsettings page');
  const origin = new URL(urls.admin).origin;
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 });
  await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('dialog', dialog => dialog.accept());
  await page.goto(`${origin}/wp-login.php`);
  await page.fill('#user_login', process.env.NTWP_TEST_USER || 'admin');
  await page.fill('#user_pass', process.env.NTWP_TEST_PASSWORD || 'admin');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(urls.admin);

  const toast = async () => {
    await page.waitForSelector('#ntwp-toast.is-visible');
    const text = await page.textContent('#ntwp-toast');
    await page.evaluate(() => document.getElementById('ntwp-toast').remove());
    return text;
  };
  const invalid = id => page.getAttribute(id, 'aria-invalid').then(value => value === 'true');

  await page.click('#ntwp-tab-overview');
  await page.keyboard.press('ArrowDown');
  check('arrow keys switch tabs', (await page.isVisible('#ntwp-panel-connection')) && !(await page.isVisible('#ntwp-panel-overview')));
  await page.reload();
  check('the tab is kept after a reload', await page.isVisible('#ntwp-panel-connection'));
  check('the API key is not in the page', !(await page.content()).includes('k'.repeat(20)));

  await page.click('#ntwp-test');
  check('connection test succeeds', /成功|Connected/.test(await toast()));
  const database = '#notion_to_wordpress_database_id';
  const id = await page.inputValue(database);
  await page.fill(database, 'nonsense');
  await page.click('#ntwp-test');
  await toast();
  check('connection test marks an invalid database', await invalid(database));
  check('unsaved changes are announced', (await page.textContent('#ntwp-save-status')) !== '');
  await page.keyboard.press('Control+s');
  await toast();
  check('an invalid database is not saved', await invalid(database));
  await page.fill(database, id);
  check('undoing a change clears the notice', (await page.textContent('#ntwp-save-status')) === '');

  await page.click('#ntwp-tab-content');
  await page.check('#enable_cdn');
  await page.selectOption('#cdn_provider', 'custom');
  await page.fill('#custom_cdn_url', 'ftp://x');
  await page.click('#ntwp-tab-advanced');
  await page.click('#ntwp-save');
  await toast();
  check('an error leads to its field on another tab', await page.evaluate(() => document.activeElement.id === 'custom_cdn_url'));
  await page.uncheck('#enable_cdn');

  await page.click('#ntwp-tab-mapping');
  await page.selectOption('#field_template', 'english');
  check('a template fills in the names', (await page.inputValue('#mapping_title')) === 'Title');
  await page.fill('#mapping_title', 'Heading');
  check('editing a name switches to custom', (await page.inputValue('#field_template')) === 'custom');
  await page.selectOption('#field_template', 'mixed');
  await page.click('#ntwp-add-field');
  await page.keyboard.type('来源');
  await page.keyboard.press('Tab');
  await page.keyboard.type('source_url');
  await page.click('#ntwp-save');
  await toast();
  await page.reload();
  check('a custom field is saved', (await page.locator('.ntwp-custom-field').count()) === 1 && (await page.inputValue('.ntwp-custom-field input >> nth=0')) === '来源');
  await page.click('.ntwp-remove-field');
  await page.click('#ntwp-save');
  await toast();
  await page.reload();
  check('a custom field is removed', (await page.locator('.ntwp-custom-field').count()) === 0);

  await page.click('#ntwp-tab-overview');
  await page.click('#ntwp-sync-full');
  await page.waitForSelector('#ntwp-progress:not([hidden])');
  await page.waitForSelector('#ntwp-result:not([hidden])', { timeout: 60000 });
  check('a full sync reports its result', (await page.getAttribute('#ntwp-result', 'data-result')) === 'completed', await page.textContent('#ntwp-result'));

  await page.click('#ntwp-tab-connection');
  await page.check('#webhook_enabled');
  await page.click('[data-copy=webhook_url]');
  await toast();
  check('the webhook address is copied', (await page.evaluate(() => navigator.clipboard.readText())) === (await page.inputValue('#webhook_url')));
  await page.click('#ntwp-save');
  await toast();
  await page.request.post(await page.inputValue('#webhook_url'), { data: { verification_token: 'from-notion' } });
  await page.click('#ntwp-refresh-token');
  await page.waitForFunction(() => document.getElementById('verification_token').value !== '');
  check('the verification token arrives', (await page.inputValue('#verification_token')) === 'from-notion');
  await page.click('#ntwp-reset-token');
  await page.waitForFunction(() => document.getElementById('verification_token').value === '');
  await page.reload();
  check('and can be reset', (await page.inputValue('#verification_token')) === '');
  await page.click('#ntwp-tab-connection');
  await page.uncheck('#webhook_enabled');

  const tabs = ['overview', 'connection', 'mapping', 'content', 'advanced', 'help'];
  const save = async language => {
    await page.click('#ntwp-tab-advanced');
    await page.selectOption('#plugin_language', language);
    await Promise.all([page.waitForNavigation(), page.click('#ntwp-save')]);
  };
  for (const [language, unexpected] of [
    ['en_US', '[\\u4e00-\\u9fff]'],
    ['zh_CN', '^(?!.*[\\u4e00-\\u9fff])[A-Za-z ]{12,}$'],
  ]) {
    await save(language);
    const left = await page.evaluate(pattern => {
      const app = document.getElementById('ntwp-app').cloneNode(true);
      app.querySelectorAll('input, textarea, pre, code, .ntwp-author, h1, a, #ntwp-log-file, #plugin_language').forEach(node => node.remove());
      const lines = app.textContent.replace(/“[^”]*”/g, '').split('\n').map(line => line.trim());
      return [...new Set(lines.filter(line => new RegExp(pattern).test(line)))];
    }, unexpected);
    check(`the interface is complete in ${language}`, left.length === 0, `${left.length}: ${left.slice(0, 4).join(' / ')}`);
    for (const tab of tabs) {
      await page.click(`#ntwp-tab-${tab}`);
      await page.evaluate(() => document.activeElement.blur());
      await screenshot(page, `settings-${language}-${tab}`);
    }
  }
  await save('auto');

  await page.setViewportSize({ width: 390, height: 844 });
  for (const tab of tabs) {
    await page.click(`#ntwp-tab-${tab}`);
    const width = await page.evaluate(() => document.getElementById('wpbody').scrollWidth);
    check(`fits a phone: ${tab}`, width <= 390, width);
    await screenshot(page, `settings-phone-${tab}`);
  }
  check('no script errors', errors.length === 0, errors.join(' | '));
  await context.close();
}

(async () => {
  const output = execFileSync('php', [path.join(__dirname, 'run.php'), '--showcase'], { encoding: 'utf8' });
  const urls = JSON.parse(output.trim().split('\n').pop());
  const browser = await chromium.launch();
  try {
    await publishedPage(browser, urls);
    await settingsPage(browser, urls);
  } finally {
    await browser.close();
  }
  console.log(`\n${total} checks, ${failed} failed`);
  process.exitCode = failed > 0 ? 1 : 0;
})().catch(error => {
  console.error(error.stack);
  process.exit(1);
});
