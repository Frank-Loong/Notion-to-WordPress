#!/usr/bin/env node
/**
 * Browser checks: the published page and the settings page, as people see them.
 *
 *   FOLDSHIP_TEST_WP_ROOT=/path/to/disposable/wp FOLDSHIP_TEST_BASE_URL=http://127.0.0.1:8099 \
 *     node tests/e2e/browser.js [folder for screenshots] [pages|settings]
 *
 * "tests/e2e/run.sh --browser [folder]" prepares all of this.
 *
 * Needs Playwright, axe-core, the mock server, and an administrator "admin" / "admin"
 * (or FOLDSHIP_TEST_USER and FOLDSHIP_TEST_PASSWORD).
 */
'use strict';

const { execFileSync } = require('child_process');
const path = require('path');
const axe = require('axe-core');
const { chromium } = require('playwright');

const shots = process.argv[2];
const part = process.argv[3];
let total = 0;
let failed = 0;
const report = (name, ok, detail = '') => {
  total += 1;
  if (!ok) failed += 1;
  console.log(
    `  ${ok ? 'PASS' : 'FAIL'} ${name}${ok || detail === '' ? '' : `  → ${detail}`}`
  );
};
const screenshot = (page, name) =>
  shots &&
  page.screenshot({ path: path.join(shots, `${name}.png`), fullPage: true });

/** Scroll through the page, and wait until formulas, diagrams and images are there. */
async function settle(page) {
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 600) {
      window.scrollTo(0, y);
      await new Promise(resolve => setTimeout(resolve, 40));
    }
    window.scrollTo(0, 0);
  });
  await page.waitForFunction(
    () =>
      [...document.querySelectorAll('.notion-equation, pre.mermaid')].every(
        node => node.dataset.rendered
      ),
    null,
    { timeout: 20000 }
  );
  await page.waitForTimeout(200);
}

/** Violations of WCAG 2.2, levels A and AA, within an element. lowContrast() covers contrast. */
async function barriers(page, inside) {
  await page.evaluate(axe.source);
  const { violations } = await page.evaluate(
    selector =>
      window.axe.run(selector, {
        runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'],
        rules: { 'color-contrast': { enabled: false } },
        iframes: false,
      }),
    inside
  );
  return violations.map(
    ({ id, nodes }) => `${id}: ${nodes[0].html.slice(0, 120)}`
  );
}

/** Visible texts whose contrast is below 4.5:1. Runs in the page. */
function lowContrast({ inside, except }) {
  const contrast = element => {
    const context = document
      .createElement('canvas')
      .getContext('2d', { willReadFrequently: true });
    const paint = color => {
      context.fillStyle = color;
      context.fillRect(0, 0, 1, 1);
    };
    const luminance = () =>
      [...context.getImageData(0, 0, 1, 1).data]
        .slice(0, 3)
        .map(value => value / 255)
        .map(value =>
          value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
        )
        .reduce(
          (sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index],
          0
        );
    const layers = [];
    for (let node = element; node; node = node.parentElement)
      layers.unshift(getComputedStyle(node).backgroundColor);
    paint('#fff');
    layers.forEach(paint);
    const background = luminance();
    paint(getComputedStyle(element).webkitTextFillColor);
    const text = luminance();
    return (
      (Math.max(text, background) + 0.05) / (Math.min(text, background) + 0.05)
    );
  };
  return [...document.querySelectorAll(`:is(${inside}), :is(${inside}) *`)]
    .filter(
      node =>
        !node.closest(except) &&
        node.offsetParent &&
        [...node.childNodes].some(
          child => child.nodeType === 3 && child.textContent.trim()
        )
    )
    .map(node => [
      contrast(node),
      node.textContent.trim().slice(0, 20),
      node.className,
    ])
    .filter(([ratio]) => ratio < 4.5)
    .map(([ratio, ...text]) => [ratio.toFixed(2), ...text].join(' '));
}

async function publishedPage(browser, urls) {
  const visit = async ([name, options, style]) => {
    const check = (label, ...result) => report(`${name}: ${label}`, ...result);
    const page = await browser.newPage(options);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    // The video player is the only thing from another site.
    await page.route(/youtube/, route =>
      route.fulfill({
        contentType: 'text/html',
        body: '<body style="background:#222">',
      })
    );
    if (style) {
      await page.route(urls.page, async route => {
        const original = await route.fetch();
        const body = (await original.text()).replace(
          '</head>',
          `<style>${style}</style></head>`
        );
        await route.fulfill({ response: original, body });
      });
    }
    const response = await page.goto(urls.page, { waitUntil: 'load' });
    check('page opens', response.status() === 200, response.status());
    await settle(page);
    const seen = await page.evaluate(() => {
      const count = selector => document.querySelectorAll(selector).length;
      return {
        dark: /^rgb\(2\d\d/.test(getComputedStyle(document.body).color),
        wider: [...document.querySelectorAll('.entry-content > .notion-block')]
          .filter(
            node =>
              Math.abs(
                node.getBoundingClientRect().width -
                  document
                    .querySelector('p.notion-block')
                    .getBoundingClientRect().width
              ) > 1
          )
          .map(node => node.className),
        formulas: count('.notion-equation .katex'),
        formulaErrors: count('.katex-error'),
        diagrams: count('pre.mermaid svg'),
        code: [
          '.notion-code .token',
          '.notion-code-copy',
          'pre.mermaid + .notion-code-copy',
        ].map(count),
        lineBrightness: Math.max(
          ...getComputedStyle(
            document.querySelector('pre.mermaid .flowchart-link')
          ).stroke.match(/\d+/g)
        ),
        rows: [
          '.notion-database-table tbody tr',
          '.notion-gallery-item',
          '.notion-board-item',
          '.notion-database-list-items li',
        ].map(count),
        boardColumns: [
          ...document.querySelectorAll('.notion-board-header .notion-tag'),
        ].map(node => node.textContent),
        callout: ['.notion-callout', '.notion-color-blue_background'].map(
          selector =>
            getComputedStyle(document.querySelector(selector))
              .backgroundColor.match(/[\d.]+/g)
              .map(Number)
        ),
        hidden: document.body.textContent.includes('HIDDEN_SENTINEL'),
        brokenImages: [...document.images]
          .filter(image => image.src && image.naturalWidth === 0)
          .map(image => image.src),
        expiring: document.documentElement.innerHTML.includes('X-Amz'),
        card: document
          .querySelector('.notion-bookmark')
          ?.textContent.includes('网页卡片标题'),
        overflow: document.documentElement.scrollWidth - window.innerWidth,
        columnTops: [...document.querySelectorAll('.notion-column')].map(node =>
          Math.round(node.getBoundingClientRect().top)
        ),
        foreign: [
          ...new Set(
            performance
              .getEntriesByType('resource')
              .map(entry => new URL(entry.name).origin)
          ),
        ].filter(origin => origin !== location.origin),
      };
    });
    check('the theme is applied', seen.dark === (name === 'dark'), seen.dark);
    check(
      'formulas are drawn',
      seen.formulas === 4 && seen.formulaErrors === 0,
      JSON.stringify([seen.formulas, seen.formulaErrors])
    );
    check(
      'source code is highlighted and has a copy button',
      seen.code[0] > 20 && seen.code[1] === 2 && seen.code[2] === 0,
      JSON.stringify(seen.code)
    );
    check('diagram is drawn', seen.diagrams === 1, seen.diagrams);
    check(
      'diagram lines stand out from the page',
      seen.lineBrightness > 128 === (name === 'dark'),
      seen.lineBrightness
    );
    check(
      'four database views show every row',
      seen.rows.every(rows => rows === 4),
      JSON.stringify(seen.rows)
    );
    check(
      'board is grouped by status',
      seen.boardColumns.join() === '进行中,已完成',
      seen.boardColumns.join()
    );
    check('hidden properties stay hidden', !seen.hidden);
    check(
      'images are stored locally and load',
      seen.brokenImages.length === 0 && !seen.expiring,
      seen.brokenImages.join()
    );
    check('bookmark shows the title of the website', seen.card);
    check(
      'a callout has the color it has in Notion',
      seen.callout[0][0] > seen.callout[0][2] &&
        seen.callout[1][0] < seen.callout[1][2],
      JSON.stringify(seen.callout)
    );
    check('no horizontal scrolling', seen.overflow <= 0, seen.overflow);
    check(
      'blocks are as wide as the text',
      seen.wider.length === 0,
      seen.wider.join(' | ')
    );
    check(
      'columns fit the screen',
      (seen.columnTops[0] === seen.columnTops[1]) === (name !== 'phone'),
      seen.columnTops.join()
    );
    // Avatars of authors and comments come from WordPress itself.
    check(
      'visitors contact no other site',
      seen.foreign.every(origin => /youtube|gravatar/.test(origin)),
      seen.foreign.join()
    );
    const unreadable = await page.evaluate(lowContrast, {
      inside: '[class*=notion-]',
      except: '.katex, svg, .notion-to-do-list',
    });
    check(
      'text has enough contrast (4.5:1)',
      unreadable.length === 0,
      unreadable.slice(0, 6).join(' | ')
    );
    const found = await barriers(page, '.entry-content');
    check('no accessibility barriers', found.length === 0, found.join(' | '));
    check('no script errors', errors.length === 0, errors.join(' | '));
    await screenshot(page, `page-${name}`);

    if (name === 'desktop') {
      await page
        .context()
        .grantPermissions(['clipboard-read', 'clipboard-write'], {
          origin: new URL(urls.page).origin,
        });
      await page.hover('.notion-code-frame');
      await page.click('.notion-code-copy');
      await page.waitForTimeout(100);
      const copied = await page.evaluate(async () => [
        await navigator.clipboard.readText(),
        document.querySelector('.notion-code-copy').textContent,
      ]);
      check(
        'source code can be copied',
        copied[0].startsWith('function greet(name) {\n  return `你好') &&
          copied[1] === 'Copied',
        copied.join(' | ')
      );
      await page.click('.notion-table-of-contents a >> text=数据库视图');
      const top = await page.evaluate(
        () => document.querySelector(':target')?.getBoundingClientRect().top
      );
      check(
        'table of contents leads to the heading',
        top >= 0 && top < 300,
        top
      );
      await page.evaluate(() => {
        document
          .querySelectorAll('h2.notion-block')
          .forEach((heading, index) => (heading.id = `theme-${index}`));
        window.scrollTo(0, 0);
      });
      const dates = page
        .locator('.notion-database .notion-table')
        .filter({
          has: page.locator('.notion-table-sort', { hasText: '日期' }),
        })
        .first();
      const column = await dates
        .locator('th')
        .evaluateAll(cells =>
          cells.findIndex(cell => cell.textContent.trim() === '日期')
        );
      const values = () =>
        dates
          .locator('tbody tr')
          .evaluateAll(
            (rows, index) => rows.map(row => row.cells[index].dataset.sort),
            column
          );
      await dates.locator('.notion-table-sort').nth(column).click();
      const sorted = await values();
      check(
        'a table is sorted by its dates',
        sorted.length > 1 &&
          sorted.every(
            (value, index) =>
              /^\d+$/.test(value) &&
              (!index || Number(value) >= Number(sorted[index - 1]))
          ),
        sorted
      );
      await page.click('.notion-table-of-contents a >> text=布局和媒体');
      const heading = await page.evaluate(() => {
        const node = document.querySelector(':target')?.closest('h2');
        return [
          node?.textContent,
          node?.getBoundingClientRect().top,
          getComputedStyle(node ?? document.body).animationName,
        ];
      });
      check(
        'also when the theme gives headings another ID',
        heading[0] === '布局和媒体' &&
          heading[1] >= 0 &&
          heading[1] < 300 &&
          heading[2] === 'notion-target',
        heading.join()
      );
      await page.click('.notion-child-page a');
      await page.waitForLoadState();
      check(
        'child page opens on this site',
        page.url().startsWith(new URL(urls.page).origin) &&
          (await page.textContent('body')).includes('子页面独立发布'),
        page.url()
      );
      await screenshot(page, 'page-child');
      await page.click('.notion-breadcrumb a >> text=我的知识库');
      await page.waitForLoadState();
      check(
        'breadcrumb leads back',
        (await page.title()).includes('我的知识库'),
        await page.title()
      );
    }
    await page.close();
  };
  console.log('\npublished page');
  await Promise.all(variants.map(visit));
}

const variants = [
  [
    'desktop',
    { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 },
    '',
  ],
  [
    'phone',
    { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 },
    '',
  ],
  [
    'dark',
    { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 },
    'body{--wp--preset--color--base:#14161a;--wp--preset--color--contrast:#e8e6e3;--wp--preset--color--contrast-2:#b9b6b0;--wp--preset--color--secondary:#b9b6b0}',
  ],
];

/** Every kind of database view, tabs, merged cells and uploaded HTML. */
async function viewsPage(browser, urls) {
  console.log('\nviews of a database');
  const visit = async ([name, options, style]) => {
    const check = (label, ...result) => report(`${name}: ${label}`, ...result);
    const page = await browser.newPage(options);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route(/tile\.openstreetmap/, route =>
      route.fulfill({
        contentType: 'image/svg+xml',
        body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><path fill="#e4ecdc" d="M0 0h256v256H0z"/></svg>',
      })
    );
    await page.goto(urls.views, { waitUntil: 'load' });
    if (style) await page.addStyleTag({ content: style });
    const database = page.locator('.notion-database');
    const tabs = database.locator('[role=tab]');
    const names = await tabs.allTextContents();
    check(
      'every view has a tab',
      names.join() === '按类型,进度,日历,排期,清单,每月字数,地图,投稿,概览',
      names.join()
    );
    const problems = [];
    for (const [index, title] of names.entries()) {
      await tabs.nth(index).click();
      const wide = await page.evaluate(() => {
        const content = document
          .querySelector('.notion-database')
          .getBoundingClientRect();
        return [...document.querySelectorAll('.notion-panel:not([hidden]) > *')]
          .filter(
            node => node.getBoundingClientRect().right > content.right + 1
          )
          .map(node => node.className);
      });
      const unreadable = await page.evaluate(lowContrast, {
        inside: '.notion-database',
        except:
          'svg, .notion-calendar-buttons :disabled, .is-continued, .notion-chart-value',
      });
      problems.push(
        ...[
          ...wide.map(text => `too wide: ${text}`),
          ...unreadable,
          ...(await barriers(page, '.notion-database')),
        ].map(text => `${title}: ${text}`)
      );
      await screenshot(page, `view-${name}-${index + 1}`);
    }
    check(
      'all are readable and fit',
      problems.length === 0,
      problems.slice(0, 5).join(' | ')
    );
    check(
      'one is visible at a time',
      (await page.locator('.notion-database .notion-panel:visible').count()) ===
        1
    );
    check(
      'no horizontal scrolling',
      await page.evaluate(
        () => document.documentElement.scrollWidth <= window.innerWidth
      )
    );

    if (name === 'desktop') {
      await tabs.last().press('ArrowRight');
      check(
        'arrow keys switch tabs',
        await tabs
          .first()
          .evaluate(
            node =>
              node === document.activeElement && node.ariaSelected === 'true'
          )
      );
      await tabs.nth(2).click();
      const month = () =>
        database
          .locator('table.notion-calendar-month:visible caption')
          .textContent();
      const latest = await month();
      await page.click('.notion-calendar-buttons button >> nth=0');
      check(
        'a calendar turns its pages',
        latest === 'July 2026' && (await month()) === 'June 2026',
        `${latest}, ${await month()}`
      );
      const hidden = page.locator('pre.mermaid');
      check('a diagram in a closed tab waits', !(await hidden.isVisible()));
      const { id } = await page.evaluate(() => ({
        id: document.querySelector('pre.mermaid').id,
      }));
      await page.goto(`${urls.views}#${id}`);
      await page.waitForSelector('pre.mermaid svg');
      const box = await hidden.locator('svg').boundingBox();
      check(
        'a link opens the tab, and the diagram is drawn',
        box.width > 100 && box.y < 900,
        JSON.stringify(box)
      );
      const frame = page
        .frames()
        .find(
          item => item !== page.mainFrame() && item.url() === 'about:srcdoc'
        );
      check(
        'uploaded HTML runs',
        (await frame.evaluate(
          () => getComputedStyle(document.body).backgroundColor
        )) === 'rgb(200, 230, 255)'
      );
      check(
        'but cannot touch the page',
        !(await page.title()).includes('ESCAPED'),
        await page.title()
      );
    }
    if (name === 'phone') {
      await tabs.nth(2).click();
      const cells = await page.evaluate(
        () =>
          [
            ...document.querySelectorAll(
              '.notion-calendar-month:not([hidden]) td'
            ),
          ].filter(node => node.offsetParent).length
      );
      check('a calendar becomes a list of days', cells === 1, cells);
    }
    check('no script errors', errors.length === 0, errors.join(' | '));
    await page.close();
  };
  await Promise.all(variants.map(visit));

  const page = await browser.newPage({ javaScriptEnabled: false });
  await page.goto(urls.views);
  const count = await page.locator('.notion-database .notion-panel').count();
  report(
    'without scripts, all views are visible',
    count === 9 &&
      (await page.locator('.notion-database .notion-panel:visible').count()) ===
        9
  );
  await page.close();
}

/** A long database on a page of the site. */
async function placedPage(browser, urls) {
  console.log('\na database on a page of the site');
  const visit = async ([name, options, style]) => {
    const check = (label, ...result) => report(`${name}: ${label}`, ...result);
    const page = await browser.newPage(options);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(urls.placed, { waitUntil: 'load' });
    if (style) await page.addStyleTag({ content: style });
    const rows = page.locator('.notion-database tbody tr:visible');
    const more = page.locator('.notion-more');
    check('50 rows at first', (await rows.count()) === 50, await rows.count());
    await screenshot(page, `placed-${name}`);
    const problems = [
      ...(await page.evaluate(lowContrast, {
        inside: '.notion-database',
        except: 'svg',
      })),
      ...(await barriers(page, '.notion-database')),
    ];
    check(
      'readable, for everybody',
      problems.length === 0,
      problems.slice(0, 5).join(' | ')
    );
    check(
      'no horizontal scrolling',
      await page.evaluate(
        () => document.documentElement.scrollWidth <= window.innerWidth
      )
    );
    await page.fill('.notion-search', '福建');
    check(
      'the search finds rows that were not shown',
      (await rows.count()) === 20 && !(await more.isVisible()),
      await rows.count()
    );
    await page.fill('.notion-search', '没有');
    check(
      'or says that there are none',
      (await rows.count()) === 0 &&
        (await page.textContent('.notion-search + .notion-database-note')) !==
          ''
    );
    await page.fill('.notion-search', '');
    await more.click();
    await more.click();
    check(
      'all rows after two more steps',
      (await rows.count()) === 120 && !(await more.isVisible()),
      await rows.count()
    );
    await page.reload();
    await page.emulateMedia({ media: 'print' });
    check(
      'paper has them all',
      (await rows.count()) === 120 && !(await more.isVisible()),
      await rows.count()
    );
    check('no script errors', errors.length === 0, errors.join(' | '));
    await page.close();
  };
  await Promise.all(variants.map(visit));
}

/** A CDN that does not answer, a diagram far down the page, and mistakes in formulas and diagrams. */
async function brokenPage(browser, urls) {
  console.log('\nmissing libraries and mistakes');
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route(/youtube/, route =>
    route.fulfill({ contentType: 'text/html', body: '' })
  );
  await page.route(/cdn\.test/, route => route.abort());
  await page.route(urls.page, async route => {
    const original = await route.fetch();
    const body = (await original.text())
      .replace(
        /(?:src|href)=(["'])[^"']*\/assets\/vendor\/([^"'?]+)[^"']*\1/g,
        'src="https://cdn.test/$2" href="https://cdn.test/$2"'
      )
      .replace(/"mermaid":\[/, '$&"https://cdn.test/mermaid.js",')
      .replace(
        /<pre[^>]*mermaid/,
        '<div class="notion-equation notion-equation-block" data-expression="\\bad{x}"></div><div style="height:300vh"></div><pre class="mermaid" data-original-code="graph LR\n  A[[ -->"></pre>$&'
      );
    await route.fulfill({ response: original, body });
  });
  await page.goto(urls.page, { waitUntil: 'load' });
  const early = await page.evaluate(() =>
    performance
      .getEntriesByType('resource')
      .some(entry => /\/mermaid[^/]*\.js/.test(entry.name))
  );
  report('Mermaid is not loaded before its diagram comes close', !early);
  await settle(page);
  const seen = await page.evaluate(() => {
    const text = selector =>
      [...document.querySelectorAll(selector)].map(node => node.textContent);
    return {
      failed: performance
        .getEntriesByType('resource')
        .filter(entry => entry.name.includes('cdn.test')).length,
      formulas: text('.notion-equation .katex').length,
      styled:
        getComputedStyle(document.querySelector('.katex-mathml')).position ===
        'absolute',
      mistakes: text('.katex-error'),
      explained: document.querySelector('.katex-error')?.title,
      diagrams: text('pre.mermaid > svg').length,
      diagram: text('.mermaid-error').join(),
      leftovers: document.querySelectorAll(
        'body > [id*="foldship-diagram"], [aria-roledescription=error]'
      ).length,
    };
  });
  report(
    'formulas are drawn without the CDN',
    seen.failed > 0 && seen.formulas === 4 && seen.styled,
    JSON.stringify(seen)
  );
  report('diagrams, too', seen.diagrams === 1, seen.diagrams);
  report(
    'a wrong formula shows its source',
    seen.mistakes.join() === '\\bad{x}' && seen.explained !== '',
    JSON.stringify(seen.mistakes)
  );
  report(
    'a wrong diagram shows its source and the reason',
    seen.diagram.includes('A[[ -->') && /error/i.test(seen.diagram),
    seen.diagram
  );
  report(
    'and leaves nothing else in the page',
    seen.leftovers === 0,
    seen.leftovers
  );
  report('no script errors', errors.length === 0, errors.join(' | '));
  await screenshot(page, 'page-broken');
  await page.close();
}

/** Content in the block format must be exactly what the editor itself would save. */
async function blockEditor(browser, urls) {
  const context = await browser.newContext();
  await context.route(/gravatar/, route => route.abort());
  const page = await context.newPage();
  await signIn(page, new URL(urls.blocks).origin);
  await page.goto(urls.blocks);
  await page.waitForFunction(
    () => window.wp?.data?.select('core/block-editor')?.getBlockCount() > 0,
    null,
    { timeout: 60000 }
  );
  const { used, invalid } = await page.evaluate(() => {
    const blocks = [];
    const collect = list =>
      list.forEach(block => {
        blocks.push(block);
        collect(block.innerBlocks);
      });
    collect(window.wp.data.select('core/block-editor').getBlocks());
    return {
      used: [...new Set(blocks.map(block => block.name.replace('core/', '')))]
        .sort()
        .join(),
      invalid: blocks
        .filter(block => !block.isValid)
        .map(
          block =>
            `${block.name}: ${block.originalContent} ≠ ${window.wp.blocks.getSaveContent(block.name, block.attributes, block.innerBlocks)}`
        ),
    };
  });
  console.log('\nblock editor');
  report(
    'texts, lists, quotes and images become blocks',
    used === 'heading,html,image,list,list-item,paragraph,quote,separator',
    used
  );
  report(
    'the editor accepts every block',
    invalid.length === 0,
    invalid.join(' | ')
  );
  await context.close();
}

async function signIn(page, origin) {
  await page.goto(`${origin}/wp-login.php`);
  // The login page moves the focus by itself after a moment.
  await page.waitForTimeout(300);
  await page.fill('#user_login', process.env.FOLDSHIP_TEST_USER || 'admin');
  await page.fill('#user_pass', process.env.FOLDSHIP_TEST_PASSWORD || 'admin');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
}

async function settingsPage(browser, urls) {
  const check = report;
  console.log('\nsettings page');
  const origin = new URL(urls.admin).origin;
  const context = await browser.newContext({
    viewport: { width: 1280, height: 900 },
    deviceScaleFactor: 2,
    colorScheme: 'light',
  });
  await context.grantPermissions(['clipboard-read', 'clipboard-write'], {
    origin,
  });
  // Avatars in the admin bar.
  await context.route(/gravatar/, route => route.abort());
  const page = await context.newPage();
  page.setDefaultTimeout(15000);
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('dialog', dialog => dialog.accept());
  // Caches that ignore "?ver=" would answer with files of another version.
  const files = [];
  page.on(
    'request',
    request =>
      /foldship\/.+\.(css|js)/.test(request.url()) && files.push(request.url())
  );
  await signIn(page, origin);
  await page.goto(urls.admin);
  check(
    'styles and scripts are part of the page',
    files.length === 0,
    files.join(' ')
  );

  const open = tab => page.click(`#foldship-tab-${tab}`);
  /** Do something, and return the message it leads to. */
  const toast = async action => {
    await page.evaluate(() =>
      document.getElementById('foldship-toast')?.remove()
    );
    await action();
    await page.waitForSelector('#foldship-toast.is-visible');
    return page.textContent('#foldship-toast');
  };
  const save = () => toast(() => page.click('#foldship-save'));
  const answer = async button => {
    await page.waitForSelector('#foldship-dialog[open]');
    await page.click(button);
  };
  const invalid = selector =>
    page.getAttribute(selector, 'aria-invalid').then(value => value === 'true');
  const focused = selector =>
    page.evaluate(wanted => document.activeElement.matches(wanted), selector);
  const synced = () =>
    page.waitForSelector('#foldship-status[data-result=completed]', {
      timeout: 60000,
    });
  // Starts to look before the click, because a small sync is over in a moment.
  const syncs = async start => {
    const done = page.evaluate(
      () =>
        new Promise((resolve, reject) => {
          const status = document.querySelector('#foldship-status');
          const voyage = document.querySelector('#foldship-voyage');
          let hasSailed = false;
          new window.MutationObserver((_, observer) => {
            hasSailed ||= !voyage.hidden;
            if (!hasSailed || status.dataset.result !== 'completed') return;
            observer.disconnect();
            resolve();
          }).observe(status, { attributes: true, subtree: true });
          setTimeout(() => reject(new Error('The sync did not end')), 60000);
        })
    );
    await Promise.all([done, start()]);
  };
  const saveIsOff = () => page.isDisabled('#foldship-save');

  await open('overview');
  await page.keyboard.press('ArrowDown');
  check(
    'arrow keys switch panes',
    (await page.isVisible('#foldship-panel-connection')) &&
      !(await page.isVisible('#foldship-panel-overview'))
  );
  await page.reload();
  check(
    'the pane is kept after a reload',
    await page.isVisible('#foldship-panel-connection')
  );
  check(
    'the API key is not in the page',
    !(await page.content()).includes('k'.repeat(20))
  );

  await page.waitForSelector('[data-row][data-result=ok]');
  const database = '#databases_0_id';
  const id = await page.inputValue(database);
  await page.click('.foldship-database summary');
  check('saving waits for a change', await saveIsOff());
  await page.fill(database, 'nonsense');
  await page.waitForTimeout(50);
  check(
    'unsaved changes are announced',
    (await page.textContent('#foldship-save-status')) !== '' &&
      !(await saveIsOff())
  );
  await page.press(database, 'Tab');
  await page.waitForSelector('[data-row][data-result=error]');
  check('a wrong database is reported while typing', await invalid(database));
  await page.click('.foldship-database summary');
  await toast(() => page.keyboard.press('Control+s'));
  check(
    'a wrong database is not saved',
    (await invalid(database)) && (await focused(database))
  );
  await page.fill(database, id);
  check(
    'undoing a change clears the notice',
    (await page.textContent('#foldship-save-status')) === '' &&
      (await saveIsOff())
  );

  const filter = page.locator('[data-database-filter]');
  await filter.locator('[data-add-filter]').click();
  const hint = filter.locator('[data-match]');
  await filter.locator('[data-filter-property]').fill('Nothing');
  check(
    'a missing property for choosing pages is pointed out',
    (await hint.textContent()) !== ''
  );
  await filter.locator('[data-filter-property]').fill('status');
  check(
    'its values are suggested',
    (await page.locator('#databases_0_values_0 option').count()) > 0 &&
      (await hint.textContent()) === ''
  );
  await filter.locator('[data-filter-value]').fill('Published');
  await filter.locator('[data-add-filter]').click();
  await filter.locator('[data-filter-property]').nth(1).fill('status');
  await filter.locator('[data-filter] select').nth(1).selectOption('1');
  await filter.locator('[data-filter-value]').nth(1).fill('Draft');
  await page.click('[data-own-names] summary');
  await page.fill('#databases_0_slug', 'Nothing');
  check(
    'a name for this database only is checked, too',
    (await page
      .locator('.foldship-mapping:has(#databases_0_slug) [data-match]')
      .textContent()) !== ''
  );
  await page.fill('#databases_0_slug', 'status');
  await save();
  await page.reload();
  const saved = await filter
    .locator('input, select')
    .evaluateAll(fields => fields.map(field => field.value).join('|'));
  check(
    'the conditions are saved',
    saved === 'status|0|Published|status|1|Draft',
    saved
  );
  check(
    'so is the own name',
    (await page.inputValue('#databases_0_slug')) === 'status'
  );
  await page.waitForSelector('[data-row][data-result=ok]');
  await page.click('.foldship-database summary');
  await screenshot(page, 'settings-filter');
  await filter.locator('[data-remove-filter]').first().click();
  await filter.locator('[data-remove-filter]').click();
  await page.fill('#databases_0_slug', '');
  await save();

  await open('content');
  await page.check('#enable_cdn');
  await page.selectOption('#cdn_provider', 'custom');
  await page.fill('#custom_cdn_url', 'ftp://x');
  await open('advanced');
  await save();
  check(
    'an error leads to its field in another pane',
    await focused('#custom_cdn_url')
  );
  await page.uncheck('#enable_cdn');

  await open('mapping');
  await page.waitForSelector('.foldship-match.is-matched');
  const match = (field, kind = 'mapping') =>
    page.textContent(`.foldship-mapping:has(#${kind}_${field}) [data-match]`);
  check(
    'the property used for a field is shown',
    (await match('categories')) === 'Category',
    await match('categories')
  );
  await page.fill('#mapping_categories', 'Reading Time');
  check(
    'and follows the entered name',
    (await match('categories')) === 'Reading time',
    await match('categories')
  );
  await page.fill('#mapping_categories', 'Nothing');
  check(
    'a missing property is pointed out',
    !(await page
      .locator('.foldship-mapping:has(#mapping_categories) .is-matched')
      .count())
  );
  await page.fill('#status_publish', 'Published, 已完成');
  check(
    'words for a status are found in Notion',
    (await match('publish', 'status')).includes('已完成'),
    await match('publish', 'status')
  );
  await page.click('#foldship-reset-mapping');
  check(
    'or pointed out as missing',
    !(await match('publish', 'status')).includes('已完成') &&
      (await match('publish', 'status')) !== ''
  );
  check(
    'the default names can be restored',
    (await match('categories')) === 'Category' &&
      (await page.inputValue('#mapping_categories')).startsWith('Categories')
  );
  await page.click('#foldship-custom-fields-add');
  await page.keyboard.type('来源');
  await page.keyboard.press('Tab');
  await page.keyboard.type('source_url');
  await save();
  await page.reload();
  const customFields = page.locator('#foldship-custom-fields [data-row]');
  check(
    'a custom field is saved',
    (await customFields.count()) === 1 &&
      (await customFields.locator('input').first().inputValue()) === '来源'
  );
  await customFields.locator('[data-remove]').click();
  await save();
  await page.reload();
  check('a custom field is removed', (await customFields.count()) === 0);

  await open('content');
  await page.locator('#foldship-placed-databases [data-remove]').click();
  await page.click('#foldship-placed-databases-add');
  await page.keyboard.type('nonsense');
  await toast(() => page.keyboard.press('Control+s'));
  check(
    'a wrong link of a database for other pages is not saved',
    await focused('#placed_databases_1_link')
  );
  const link = `https://www.notion.so/${'a'.repeat(32)}?v=${'b'.repeat(32)}`;
  await page.fill('#placed_databases_1_link', `${link}&pvs=4`);
  await save();
  await page.reload();
  check(
    'a right one is saved',
    (await page.inputValue('#placed_databases_0_link')) === link
  );
  await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
  await toast(() => page.click('#foldship-placed-databases [data-shortcode]'));
  const shortcode = await page.evaluate(() => navigator.clipboard.readText());
  check(
    'its shortcode can be copied',
    shortcode === `[foldship_database link="${link}"]` &&
      (await page.inputValue('#placed_databases_0_link')) === link,
    shortcode
  );
  await screenshot(page, 'settings-placed');
  await page.click('#foldship-placed-databases [data-remove]');
  await save();

  await open('advanced');
  await page.selectOption('#debug_level', '4');
  await save();
  await page.click('#foldship-create-index');
  await page.waitForSelector('#foldship-remove-index:not([hidden])');
  await page.click('#foldship-remove-index');
  await page.waitForSelector('#foldship-create-index:not([hidden])');
  check(
    'the database index can be created and removed',
    !(await page.isVisible('#foldship-remove-index'))
  );

  // Start over, the way a new site begins.
  await open('connection');
  await page.click('#foldship-remove-key');
  await page.click('.foldship-database summary');
  await page.click('.foldship-database [data-remove]');
  await save();
  await open('overview');
  check(
    'a site without a connection shows the first steps',
    (await page.isVisible('#foldship-setup')) &&
      !(await page.isVisible('#foldship-status'))
  );
  await page.waitForTimeout(300);
  await screenshot(page, 'settings-setup');
  const handbook = 'a0000000000040008000000000c0de00';
  const mock = data =>
    page.request.post(
      process.env.FOLDSHIP_NOTION_API_BASE.replace(/v1\/?$/, '__put'),
      { data }
    );
  const plain = (title, more = {}) => ({
    id: handbook,
    parent: { type: 'workspace', workspace: true },
    icon: { type: 'emoji', emoji: '📘' },
    url: `https://www.notion.so/${handbook}`,
    properties: { title: { type: 'title', title: [{ plain_text: title }] } },
    ...more,
  });
  await mock({ pages: [plain('Handbook')], blocks: { [handbook]: [] } });
  const offered = page.locator('#foldship-setup-sources .foldship-source');
  await page.fill('#foldship-setup-key', `ntn_${'k'.repeat(40)}`);
  await offered.first().waitFor();
  const titles = await offered.locator('.foldship-label').allTextContents();
  check(
    'the key shows what it can read',
    titles.includes('Handbook') && titles.length >= 2,
    titles.join()
  );
  await offered.filter({ hasText: 'Handbook' }).click();
  check(
    'a click chooses it',
    (await page.inputValue('#foldship-setup-database')).endsWith(handbook) &&
      (await page
        .locator('#foldship-setup-sources [aria-pressed=true]')
        .count()) === 1
  );
  check(
    'the list has no barriers',
    (await barriers(page, '#foldship-setup')).length === 0,
    (await barriers(page, '#foldship-setup')).join(' | ')
  );
  await page.waitForTimeout(300);
  await screenshot(page, 'settings-setup-sources');
  await page.click('#foldship-setup-start');
  await answer('#foldship-dialog button:not([value=yes])');
  check(
    'a page is not published without confirmation',
    await page.isVisible('#foldship-setup')
  );
  await page.fill(
    '#foldship-setup-database',
    'https://www.notion.so/0123456789abcdef0123456789abcdef'
  );
  await toast(() => page.click('#foldship-setup-start'));
  check(
    'a database without access is explained',
    (await focused('#foldship-setup-database')) &&
      (await invalid('#foldship-setup-database'))
  );
  await page.fill('#foldship-setup-database', id);
  await page.keyboard.press('Enter');
  await synced();
  check(
    'key and database are enough to start',
    !(await page.isVisible('#foldship-setup')),
    await page.textContent('#foldship-status-title')
  );
  check('nothing is left to save', await saveIsOff());
  const recent = page.locator('#foldship-recent li');
  await recent.first().waitFor();
  const posts = await recent
    .locator('a')
    .evaluateAll(links => links.map(link => link.href));
  check(
    'the posts are listed, with a link to Notion',
    posts.some(link => link.startsWith(process.env.FOLDSHIP_TEST_BASE_URL)) &&
      posts.some(link => link.startsWith('https://www.notion.so/')),
    posts.join(' ')
  );
  check(
    'nothing has to be explained while posts are public',
    !(await page.isVisible('#foldship-drafts'))
  );

  // A database where the status of every page means something else to Foldship.
  const api = process.env.FOLDSHIP_NOTION_API_BASE;
  const { results: pages } = await (
    await page.request.post(`${api}databases/${id}/query`, { data: {} })
  ).json();
  const setStatus = async change => {
    await mock({
      pages: pages.map(item => ({
        ...item,
        last_edited_time: new Date(Date.now() + 120000).toISOString(),
        properties: change(item.properties),
      })),
    });
    await syncs(() => page.click('#foldship-sync-smart'));
  };
  // Only WordPress still knows the post of another database.
  const nonce = await (
    await page.request.get(
      `${process.env.FOLDSHIP_TEST_BASE_URL}/wp-admin/admin-ajax.php?action=rest-nonce`
    )
  ).text();
  const others = posts
    .map(link => new URL(link).searchParams.get('p'))
    .filter(Boolean);
  const setOthers = status =>
    Promise.all(
      others.map(post =>
        page.request.post(
          `${process.env.FOLDSHIP_TEST_BASE_URL}/?rest_route=/wp/v2/posts/${post}`,
          { headers: { 'X-WP-Nonce': nonce }, data: { status } }
        )
      )
    );
  await setOthers('draft');
  await setStatus(properties => ({
    ...properties,
    Status: { ...properties.Status, select: { name: 'Unknown' } },
  }));
  await page.waitForSelector('#foldship-drafts:not([hidden])');
  check(
    'drafts are explained when nothing is public',
    (await page.textContent('[data-count=published]')).trim() === '0'
  );
  check(
    'the explanation has no barriers',
    (await barriers(page, '#foldship-panel-overview')).length === 0,
    (await barriers(page, '#foldship-panel-overview')).join(' | ')
  );
  await screenshot(page, 'settings-drafts');
  await page.click('#foldship-open-fields');
  check(
    'and lead to the status names',
    await page.isVisible('#status_publish')
  );
  const publicNames = await page.inputValue('#status_publish');
  await page.fill('#status_publish', `${publicNames},Unknown`);
  await save();
  await open('overview');
  await page.click('#foldship-sync-smart');
  await page.waitForFunction(
    () =>
      document.querySelector('[data-count=published]').textContent.trim() !==
      '0'
  );
  await synced();
  check(
    'a sync with the right name publishes them',
    !(await page.isVisible('#foldship-drafts'))
  );
  await open('mapping');
  await page.fill('#status_publish', publicNames);
  await save();
  await setOthers('publish');
  await open('overview');
  await setStatus(properties => properties);

  await open('connection');
  const more = page.locator('#foldship-more-sources .foldship-source');
  await more.filter({ hasText: 'Handbook' }).waitFor();
  check(
    'other databases and pages are offered',
    !(await more.allTextContents())
      .join()
      .includes(await page.textContent('[data-database-title]'))
  );
  await screenshot(page, 'settings-more-sources');
  await more.filter({ hasText: 'Handbook' }).click();
  const added = page.locator('.foldship-database').last();
  await added.and(page.locator('[data-result=ok]')).waitFor();
  check(
    'one click adds a page',
    /Handbook/.test(
      await added.locator('[data-database-title]').textContent()
    ) &&
      /subpages/.test(
        await added.locator('[data-database-status]').textContent()
      )
  );
  check(
    'as a public page',
    (await added.locator('select').nth(0).inputValue()) === 'page' &&
      (await added.locator('select').nth(1).inputValue()) === 'publish'
  );
  check(
    'and it is no longer offered',
    (await more.filter({ hasText: 'Handbook' }).count()) === 0
  );
  await added.locator('[data-remove]').click();
  await more.filter({ hasText: 'Handbook' }).waitFor();
  check('nothing has changed after removing it', await saveIsOff());
  await mock({ pages: [plain('Handbook', { in_trash: true })] });
  await open('overview');

  const fresh = 'a0000000000040008000000000c0de01';
  await mock({
    pages: [
      plain('Brand new', {
        id: fresh,
        parent: { type: 'database_id', database_id: id },
      }),
    ],
    blocks: { [fresh]: [] },
  });
  await page.click('#foldship-sync-preview');
  await page.waitForSelector('#foldship-preview:not([hidden])');
  const plan = await page.textContent('#foldship-preview');
  check(
    'a preview names new pages and their status',
    /1 new/.test(plan) && /Brand new/.test(plan) && /Draft/.test(plan),
    plan
  );
  check(
    'it has no barriers',
    (await barriers(page, '#foldship-preview')).length === 0
  );
  await screenshot(page, 'settings-preview');
  await mock({
    pages: [
      plain('Brand new', {
        id: fresh,
        parent: { type: 'database_id', database_id: id },
        in_trash: true,
      }),
    ],
  });

  await page.click('#foldship-sync-full');
  await answer('#foldship-dialog button:not([value=yes])');
  check(
    'a full sync can be declined',
    !(await page.isVisible('#foldship-voyage'))
  );
  await syncs(async () => {
    await page.click('#foldship-sync-full');
    await answer('#foldship-dialog-yes');
  });
  check(
    'a full sync reports its result',
    /2/.test(await page.textContent('#foldship-status-text')),
    await page.textContent('#foldship-status-text')
  );
  check(
    'the history lists it',
    (await page.locator('#foldship-history li').count()) >= 2
  );

  await page.reload();
  await open('advanced');
  await page.click('#foldship-view-log');
  await page.waitForSelector('#foldship-log:not([hidden])');
  check(
    'the log can be read',
    /^\d{4}-\d\d-\d\d .+/m.test(await page.textContent('#foldship-log')),
    await page.textContent('#foldship-log')
  );
  await page.click('#foldship-clear-logs');
  await toast(() => answer('#foldship-dialog-yes'));
  check('and cleared', !(await page.isVisible('#foldship-logs')));

  await open('sync');
  check(
    'webhook settings appear with the webhook',
    !(await page.isVisible('#webhook_url'))
  );
  const enabled = page.waitForResponse(response =>
    response.request().postData()?.includes('enable_webhook')
  );
  const hiddenTest = await page.isHidden('#foldship-test-notification');
  await page.fill('#notify_url', 'http://chat.example.test/hook');
  await page.click('#foldship-test-notification');
  await page.waitForSelector('text=Enter an address that starts with https://');
  check('a notification can be tried before it is saved', hiddenTest);
  await page.fill('#notify_url', '');
  await page.check('#webhook_enabled');
  await enabled;
  await page.waitForSelector('#webhook_enabled:enabled');
  check(
    'the switch needs no saving',
    (await saveIsOff()) && (await page.isVisible('#webhook_url'))
  );
  const webhook = await page.inputValue('#webhook_url');
  const status = () => page.textContent('#foldship-webhook-status');
  check(
    'and the site can reach its address',
    /Waiting/.test(await status()),
    await status()
  );
  await toast(() => page.click('[data-copy=webhook_url]'));
  check(
    'the webhook address is copied',
    (await page.evaluate(() => navigator.clipboard.readText())) === webhook
  );
  const message = await toast(() =>
    page.request.post(webhook, { data: { verification_token: 'from-notion' } })
  );
  check(
    'the verification token appears by itself',
    (await page.inputValue('#verification_token')) === 'from-notion' &&
      /token/i.test(message),
    message
  );
  await screenshot(page, 'settings-webhook');
  await page.request.post(webhook, { data: { type: 'comment.created' } });
  await page.request.post(webhook, {
    data: { type: 'page.content_updated', entity: { type: 'page', id: 'x' } },
  });
  await page.waitForFunction(() =>
    document.querySelector(
      '#foldship-webhook-status.is-success, #foldship-webhook-status.is-warning'
    )
  );
  check(
    'and the first event, too',
    /Connected|refused/i.test(await status()),
    await status()
  );
  await page.click('#foldship-reset-token');
  await answer('#foldship-dialog-yes');
  await page.waitForFunction(
    () => document.getElementById('verification_token').value === ''
  );
  await page.reload();
  check(
    'the token can be reset',
    (await page.inputValue('#verification_token')) === ''
  );
  await open('sync');
  const disabled = page.waitForResponse(response =>
    response.request().postData()?.includes('enable_webhook')
  );
  await page.uncheck('#webhook_enabled');
  await disabled;
  await page.reload();
  check(
    'and the webhook turned off',
    !(await page.isChecked('#webhook_enabled')) &&
      !(await page.isVisible('#webhook_url'))
  );

  await open('help');
  const update = {
    version: '99.0.0',
    url: '/wp-admin/update.php?action=upgrade-plugin',
    notes: '',
  };
  await toast(() => page.click('#foldship-check-update'));
  check(
    'the site cannot reach GitHub in this test',
    !(await page.isVisible('#foldship-update'))
  );
  const answerWith = async data => {
    await page.route(
      '**/admin-ajax.php',
      route => route.fulfill({ json: { success: true, data } }),
      { times: 1 }
    );
    await page.click('#foldship-check-update');
  };
  await answerWith({ version: '', url: '', notes: '' });
  await page.waitForFunction(() =>
    /newest/.test(document.getElementById('foldship-update-status').textContent)
  );
  check(
    'the newest version needs no update',
    !(await page.isVisible('#foldship-update'))
  );
  await answerWith(update);
  await page.waitForSelector('#foldship-update:not([hidden])');
  check(
    'a newer version can be installed',
    /99\.0\.0/.test(await page.textContent('#foldship-update-status')) &&
      !(await page.isVisible('#foldship-check-update'))
  );
  await screenshot(page, 'settings-update');
  await page.reload();

  const panes = [
    'overview',
    'connection',
    'sync',
    'mapping',
    'content',
    'advanced',
    'help',
  ];
  const show = async pane => {
    await open(pane);
    await page.evaluate(() => document.activeElement.blur());
    // Texts that come from Notion, and the animation of the pane.
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(300);
  };
  const setLanguage = async language => {
    await open('advanced');
    await page.selectOption('#plugin_language', language);
    await Promise.all([page.waitForNavigation(), page.click('#foldship-save')]);
  };
  const readable = async name => {
    const texts = await page.evaluate(lowContrast, {
      inside: '#foldship-app',
      except: 'svg, :disabled, option, .screen-reader-text',
    });
    check(
      `text has enough contrast: ${name}`,
      texts.length === 0,
      texts.slice(0, 6).join(' | ')
    );
    const found = await barriers(page, '#foldship-app');
    check(
      `no accessibility barriers: ${name}`,
      found.length === 0,
      found.join(' | ')
    );
  };
  for (const [language, unexpected] of [
    ['en_US', '[\\u4e00-\\u9fff]'],
    ['zh_CN', '^(?!.*[\\u4e00-\\u9fff])[A-Za-z ]{12,}$'],
  ]) {
    await setLanguage(language);
    const left = await page.evaluate(pattern => {
      const app = document.getElementById('foldship-app').cloneNode(true);
      app
        .querySelectorAll(
          'input, textarea, pre, code, h1, .foldship-author, .foldship-brand, a, [data-database-title], #foldship-log-file, #plugin_language'
        )
        .forEach(node => node.remove());
      const lines = `${app.innerText}\n${JSON.stringify(window.foldship.i18n)}`
        .replace(/“[^”]*”/g, '')
        .split('\n')
        .map(line => line.trim());
      return [...new Set(lines.filter(line => new RegExp(pattern).test(line)))];
    }, unexpected);
    check(
      `the interface is complete in ${language}`,
      left.length === 0,
      `${left.length}: ${left.slice(0, 4).join(' / ')}`
    );
    for (const pane of panes) {
      await show(pane);
      if (language === 'en_US') await readable(`light, ${pane}`);
      await screenshot(page, `settings-${language}-${pane}`);
    }
  }
  // The languages that need the most room, and one from right to left.
  for (const language of ['ar', 'de_DE', 'ru_RU']) {
    await setLanguage(language);
    const direction = await page.evaluate(
      () => getComputedStyle(document.getElementById('foldship-app')).direction
    );
    check(
      `direction of the text in ${language}`,
      direction === (language === 'ar' ? 'rtl' : 'ltr'),
      direction
    );
    for (const width of [1280, 390]) {
      await page.setViewportSize({ width, height: 900 });
      for (const pane of panes) {
        await show(pane);
        const cut = await page.evaluate(cutTexts);
        check(
          `everything fits in ${language}: ${pane}, ${width}`,
          cut.length === 0,
          cut.join(' | ')
        );
        await screenshot(page, `settings-${language}-${width}-${pane}`);
      }
    }
    await page.setViewportSize({ width: 1280, height: 900 });
  }
  await setLanguage('en_US');
  await page.emulateMedia({ colorScheme: 'dark' });
  for (const pane of panes) {
    await show(pane);
    await readable(`dark, ${pane}`);
    await screenshot(page, `settings-dark-${pane}`);
  }
  await page.emulateMedia({ colorScheme: 'light' });
  await setLanguage('auto');

  await page.setViewportSize({ width: 390, height: 844 });
  for (const pane of panes) {
    await show(pane);
    const width = await page.evaluate(
      () => document.documentElement.scrollWidth
    );
    check(`fits a phone: ${pane}`, width <= 390, width);
    await screenshot(page, `settings-phone-${pane}`);
  }
  check('no script errors', errors.length === 0, errors.join(' | '));
  const session = await context.storageState();
  await context.close();
  return session;
}

/** Runs in the page: texts that are cut off or stick out of the page. */
function cutTexts() {
  const app = document.getElementById('foldship-app');
  const visible = [...app.querySelectorAll('*')].filter(
    node =>
      node.checkVisibility() &&
      !node.closest('.screen-reader-text, svg, pre, [role=tablist]')
  );
  const page = document.documentElement.clientWidth;
  return visible
    .filter(node => {
      const { left, right, width } = node.getBoundingClientRect();
      const isCut =
        /^(BUTTON|A|SPAN|H2|H3|LABEL)$/.test(node.tagName) &&
        node.scrollWidth > node.clientWidth + 1 &&
        node.clientWidth > 0;
      return width > 0 && (left < -1 || right > page + 1 || isCut);
    })
    .map(
      node =>
        `${node.tagName}#${node.id}.${node.className} ${node.textContent.trim().slice(0, 40)}`
    )
    .slice(0, 5);
}

async function postScreens(browser, urls, storageState) {
  console.log('\npost list and editor');
  const check = report;
  const origin = new URL(urls.admin).origin;
  const context = await browser.newContext({
    viewport: { width: 1280, height: 900 },
    deviceScaleFactor: 2,
    storageState,
  });
  await context.route(/gravatar/, route => route.abort());
  const page = await context.newPage();
  page.setDefaultTimeout(15000);
  const notice = () => page.textContent('.notice-success');

  await page.goto(`${origin}/wp-admin/edit.php`);
  const row = page.locator('#the-list tr', { hasText: '我的知识库' });
  check(
    'the list links to Notion',
    /^https:\/\/www\.notion\.so\/[0-9a-f]{32}$/.test(
      await row.locator('.foldship_open a').getAttribute('href')
    )
  );
  await row.hover();
  await Promise.all([
    page.waitForNavigation(),
    row.locator('.foldship_sync a').click(),
  ]);
  check(
    'a post can be updated from the list',
    /: \d/.test(await notice()),
    await notice()
  );
  await page.reload();
  check(
    'the message is shown once',
    (await page.locator('.notice-success').count()) === 0
  );
  await page.check('#cb-select-all-1');
  await page.selectOption('#bulk-action-selector-top', 'foldship_sync_posts');
  await Promise.all([page.waitForNavigation(), page.click('#doaction')]);
  check('several at once, too', /: \d/.test(await notice()), await notice());
  await screenshot(page, 'post-list');

  await page.goto(urls.page);
  const bar = page.locator('#wp-admin-bar-foldship');
  check(
    'the page itself leads to Notion',
    /^https:\/\/www\.notion\.so\/[0-9a-f]{32}$/.test(
      await bar.locator('> a').getAttribute('href')
    )
  );
  await bar.hover();
  await screenshot(page, 'admin-bar');
  const [updated] = await Promise.all([
    page.waitForNavigation(),
    bar.locator('#wp-admin-bar-foldship-sync a').click(),
  ]);
  check(
    'and can be updated there',
    updated.status() === 200 &&
      page.url().startsWith(origin) &&
      !page.url().includes('wp-admin') &&
      (await bar.count()) === 1,
    page.url()
  );
  const visitor = await browser.newPage();
  await visitor.goto(urls.page);
  check(
    'visitors see none of it',
    (await visitor.locator('#wp-admin-bar-foldship').count()) === 0
  );
  await visitor.close();

  const keep = 'input[name=_notion_protect_from_deletion]';
  const id = new URL(urls.page).searchParams.get('p');
  const editor = `${origin}/wp-admin/post.php?post=${id}&action=edit`;
  const saved = page.waitForResponse(
    response => /meta-box-loader/.test(response.url()),
    { timeout: 30000 }
  );
  await page.goto(editor);
  await page.waitForSelector('.editor-header, .edit-post-header');
  await page.evaluate(() =>
    window.wp.data
      .dispatch('core/preferences')
      .set('core/edit-post', 'welcomeGuide', false)
  );
  await page.waitForSelector(keep, { state: 'attached' });
  await page.evaluate(name => document.querySelector(name).click(), keep);
  await screenshot(page, 'post-editor');
  await page.evaluate(() => {
    window.wp.data.dispatch('core/editor').editPost({ meta: {} });
    return window.wp.data.dispatch('core/editor').savePost();
  });
  await saved;
  await page.goto(editor);
  await page.waitForSelector(keep, { state: 'attached' });
  check('the editor can protect a post', await page.isChecked(keep));
  await context.close();
}

(async () => {
  const output = execFileSync(
    'php',
    [path.join(__dirname, 'run.php'), '--showcase'],
    { encoding: 'utf8' }
  );
  const urls = JSON.parse(output.trim().split('\n').pop());
  const browser = await chromium.launch();
  try {
    if (part === 'settings') {
      await postScreens(browser, urls, await settingsPage(browser, urls));
    } else {
      await publishedPage(browser, urls);
      await placedPage(browser, urls);
      await Promise.all([
        viewsPage(browser, urls),
        brokenPage(browser, urls),
        blockEditor(browser, urls),
      ]);
    }
  } finally {
    await browser.close();
  }
  console.log(`\n${total} checks, ${failed} failed`);
  process.exitCode = failed > 0 ? 1 : 0;
})().catch(error => {
  console.error(error.stack);
  process.exit(1);
});
