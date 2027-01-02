#!/usr/bin/env node
/**
 * The pictures of the documentation, taken from the real plugin in English and Chinese,
 * and those for WordPress.org, in the folder .wordpress-org next to them.
 *
 *   tests/e2e/run.sh --demo images [folder for the films of demo-promo.js]
 *
 * which runs this once for each language, at the same time.
 *
 * Needs what browser.js needs, and ffmpeg with WebP and SVT-AV1. The content is in demo-content.php.
 */
'use strict';

const { execFileSync } = require('child_process');
const fs = require('fs');
const { capture, film } = require('./demo-blocks.js');
const { promo } = require('./demo-promo.js');
const { Recording } = require('./demo-recording.js');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright');

const site = process.env.FOLDSHIP_TEST_BASE_URL;
const root = path.resolve(__dirname, '../..');
const images = path.resolve(process.argv[2] || 'images');
const directory = '../.wordpress-org';
const language = process.argv[3];
const films = process.argv[4] && path.resolve(process.argv[4]);
const languages = { en: '', zh: '-zh_CN' };
const webp = name => path.join(images, `${name}.webp`);
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));

async function still(name, image, width) {
  const file = path.join(images, name);
  if (!width) fs.writeFileSync(file, image);
  else
    execFileSync(
      'ffmpeg',
      [
        '-y',
        '-v',
        'error',
        '-i',
        '-',
        '-vf',
        `scale=${width}:-2:flags=lanczos`,
        ...(name.endsWith('.png') ? [] : ['-c:v', 'libwebp', '-quality', '88']),
        file,
      ],
      { input: image }
    );
  console.log(`${name}  ${Math.round(fs.statSync(file).size / 1024)} KB`);
}

/** Everything that comes into view while scrolling is there. */
async function settle(page) {
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 500) {
      window.scrollTo(0, y);
      await new Promise(resolve => setTimeout(resolve, 60));
    }
    window.scrollTo(0, 0);
  });
  await page.waitForFunction(() =>
    [...document.querySelectorAll('.notion-equation, pre.mermaid')].every(
      node => node.dataset.rendered || !node.offsetParent
    )
  );
  await pause(300);
}

/** Screenshots in frames of a browser, on the color of the icon. */
function composition(
  windows,
  { width, height, title = '', text = '', header = '' }
) {
  const frame = ({ image, style }) =>
    `<div class="window" style="${style}"><i></i><i></i><i></i><img src="data:image/png;base64,${image.toString('base64')}"></div>`;
  const icon = fs.readFileSync(path.join(root, 'assets/icon.svg'), 'utf8');
  return `<!doctype html><style>
    body { margin: 0; width: ${width}px; height: ${height}px; position: relative; overflow: hidden; font-family: Inter, "Noto Sans CJK SC", "Helvetica Neue", sans-serif;
      background: radial-gradient(120% 130% at 15% 0%, #ffe9df, #ffc3b0 55%, #ff9d86); }
    .window { position: absolute; border-radius: 12px; overflow: hidden; background: #fff; box-shadow: 0 30px 70px rgb(120 30 10 / 28%), 0 4px 14px rgb(120 30 10 / 14%); padding-top: 30px; }
    .window img { display: block; width: 100%; }
    .window i { position: absolute; top: 10px; left: 14px; width: 10px; height: 10px; border-radius: 50%; background: #ff6058; }
    .window i + i { left: 31px; background: #ffbd2e; }
    .window i + i + i { left: 48px; background: #28c941; }
    header { position: absolute; left: 72px; top: 150px; width: 470px; color: #3c130a; }
    header svg { width: 104px; filter: drop-shadow(0 10px 20px rgb(120 30 10 / 25%)); }
    h1 { margin: 22px 0 10px; font-size: 74px; letter-spacing: -0.035em; line-height: 1; }
    p { margin: 0; font-size: 29px; line-height: 1.35; }
  </style>${title && `<header style="${header}">${icon}<h1>${title}</h1><p>${text}</p></header>`}${windows.map(frame).join('')}`;
}

const run = (...options) =>
  execFileSync('php', [path.join(__dirname, 'run.php'), ...options], {
    encoding: 'utf8',
  });

/** What the drawn windows say. */
const words = {
  en: {
    tools: 'Developer tools',
    sections: [
      'Get started',
      'Workers',
      'Developer connections',
      'Personal access tokens',
    ],
    start: 'Create a connection',
    add: 'New connection',
    columns: ['Connection', 'Authentication', 'Owner'],
    name: 'Connection name',
    method: 'Authentication method',
    token: 'API token',
    create: 'Create connection',
    tabs: ['Configuration', 'Content access', 'Webhooks'],
    never: 'Never expires',
    copied: 'Copied',
    capabilities: 'Capabilities',
    read: 'Read content',
    none: 'This connection cannot read anything yet.',
    edit: 'Edit access',
    pages: ['Paper Boat', 'Shopping list', 'Travel plans'],
    save: 'Save',
    done: 'Foldship can read this database',
  },
  zh: {
    tools: '开发者工具',
    sections: ['开始', 'Workers', '开发者连接', '个人访问令牌'],
    start: '创建连接',
    add: '新连接',
    columns: ['连接', '授权类型', '所有者'],
    name: '连接名称',
    method: '验证方式',
    token: 'API 令牌',
    create: '创建连接',
    tabs: ['配置', '内容访问权限', 'Webhooks'],
    never: '永不过期',
    copied: '已复制',
    capabilities: '功能',
    read: '读取内容',
    none: '这个连接还不能访问任何内容。',
    edit: '编辑访问权限',
    pages: ['纸船笔记', '购物清单', '旅行计划'],
    save: '保存',
    done: 'Foldship 现在可以读取这个数据库',
  },
};
const fonts = 'Inter, "Noto Sans CJK SC", "Helvetica Neue", sans-serif';

/** What to click in Notion, redrawn in a simple way: create a connection, copy its token, choose the database. */
async function connecting(page, language) {
  const say = words[language];
  const tabs = (name, list, here) =>
    `<nav>${list.map((tab, index) => `<span id="${name}-${index}"${index === here ? ' class="is-here"' : ''}>${tab}</span>`).join('')}</nav>`;
  const copy =
    '<svg id="copy" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#787774" stroke-width="1.6"><rect x="2.5" y="2.5" width="11" height="11" rx="2.5"/><path d="M6.5 17.5H15a2.5 2.5 0 0 0 2.5-2.5V6.5"/></svg>';
  await page.setViewportSize({ width: 800, height: 450 });
  await page.setContent(`<!doctype html><style>
    * { box-sizing: border-box; } [hidden] { display: none !important; }
    body { margin: 0; width: 800px; height: 450px; overflow: hidden; display: grid; place-items: center; font: 17px/1.5 ${fonts}; color: #37352f; background: linear-gradient(#ffd9c9, #fff0e4); }
    main { position: relative; width: 744px; height: 402px; border-radius: 14px; overflow: hidden; background: #fff; box-shadow: 0 26px 60px rgb(120 40 20 / 22%); }
    #path { padding: 12px 22px; color: #5f5e5b; font-size: 15px; } #path i { margin: 0 9px; color: #c0bdb9; font-style: normal; }
    main > section { padding: 4px 44px; } h1 { margin: 0 0 12px; font-size: 29px; line-height: 40px; }
    nav { display: flex; gap: 8px; margin: 0 0 22px -14px; color: #787774; } nav span { padding: 5px 14px; border-radius: 99px; } nav .is-here { color: #37352f; font-weight: 600; background: #f1f0ef; }
    button { font: inherit; font-size: 16px; font-weight: 600; height: 38px; padding: 0 15px; border: 0; border-radius: 8px; color: #fff; background: #2383e2; }
    table { width: 100%; margin-top: 12px; border-collapse: collapse; color: #787774; font-size: 15px; } th { padding: 9px 12px; border: solid #eeeceb; border-width: 1px 0; text-align: left; font-weight: 400; }
    label { display: block; margin-bottom: 14px; font-size: 15px; font-weight: 600; } label.is-plain { color: #787774; font-weight: 400; }
    .field { display: flex; align-items: center; height: 42px; padding: 0 13px; margin-top: 6px; border: 1px solid #e3e0dd; border-radius: 8px; font-size: 17px; font-weight: 400; color: #37352f; background: #f9f8f7; }
    .is-typed { border-color: #2383e2; background: #fff; } .is-typed::after { content: ""; width: 1.5px; height: 21px; margin-left: 2px; background: #37352f; } .is-chosen { border: 1.5px solid #2383e2; background: #fff; }
    .dot { width: 18px; height: 18px; margin-right: 11px; border: 5px solid #2383e2; border-radius: 50%; }
    #copied { margin-left: auto; margin-right: 10px; color: #2d7a4b; font-size: 15px; font-weight: 600; visibility: hidden; }
    .card { padding: 20px 26px 12px; border: 1px solid #eeeceb; border-radius: 12px; } .card small { display: block; margin: -8px 0 12px; color: #91918e; font-size: 14px; }
    .box { width: 20px; height: 20px; flex: none; margin-right: 11px; border: 1.5px solid #c8c5c1; border-radius: 5px; color: #fff; font: 700 14px/17px sans-serif; text-align: center; }
    .is-on .box { border-color: #2383e2; background: #2383e2; } .is-on .box::before { content: "✓"; }
    .line { display: flex; align-items: center; padding: 9px 0; } .pages .line { padding: 11px 4px; border-top: 1px solid #f0eeec; } .ok { color: #2d7a4b; font-weight: 600; }
    .veil { position: absolute; inset: 0; display: grid; place-items: center; background: rgb(15 15 15 / 50%); } .veil > div { width: 440px; padding: 24px 28px; border-radius: 14px; background: #fff; box-shadow: 0 14px 44px rgb(0 0 0 / 22%); } .veil h1 { margin: 0 0 14px; font-size: 20px; line-height: 28px; } .veil footer { margin-top: 18px; text-align: right; }
  </style><main><div id="path">${say.tools}<span id="path-1" hidden><i>/</i>${say.sections[2]}</span><span id="path-2" hidden><i>/</i>Foldship</span></div>
  <section id="tools"><h1>${say.tools}</h1>${tabs('section', say.sections, 0)}
    <div id="start" style="font-size:21px;font-weight:600;padding-top:14px">${say.start}</div>
    <div id="list" style="text-align:right" hidden><button id="add">＋ ${say.add}</button><table><tr>${say.columns.map(name => `<th>${name}</th>`).join('')}</tr></table></div></section>
  <section id="connection" hidden><h1>Foldship</h1>${tabs('tab', say.tabs, 0)}
    <div id="configuration" class="card"><label class="is-plain">${say.token}<span class="field">••••••••••••••••••••••••<b id="copied">✓ ${say.copied}</b>${copy}</span></label><small>${say.never}</small><label style="margin:20px 0 0">${say.capabilities}</label><div class="line is-on"><i class="box"></i>${say.read}</div></div>
    <div id="access" class="card" hidden><div id="none"><p style="margin:0 0 16px;color:#787774">${say.none}</p><button id="edit" style="margin-bottom:8px">${say.edit}</button></div><div id="given" hidden><div class="line">⛵&ensp;${say.pages[0]}</div><p class="ok" style="margin:6px 0 10px">✓ ${say.done}</p></div></div></section>
  <div class="veil" id="form" hidden><div><h1>${say.add}</h1><label>${say.name}<span class="field is-typed" id="name"></span></label><label>${say.method}<span class="field is-chosen"><i class="dot"></i>${say.token}</span><span class="field" style="background:#fff"><i class="dot" style="border:1.5px solid #c8c5c1"></i>OAuth</span></label><footer><button id="create">${say.create}</button></footer></div></div>
  <div class="veil" id="choice" hidden><div><h1>${say.edit}</h1><div class="pages">${say.pages.map((name, index) => `<div class="line" id="page-${index}"><i class="box"></i>${['⛵', '🛒', '🧳'][index]}&ensp;${name}</div>`).join('')}</div><footer><button id="save">${say.save}</button></footer></div></div></main>`);
  await page.evaluate(() => {
    const $ = selector => document.querySelector(selector);
    const on = (id, action) => $(id).addEventListener('click', action);
    const swap = (from, to) => {
      $(from).hidden = true;
      $(to).hidden = false;
    };
    const go = tab => {
      tab.parentNode.querySelector('.is-here').classList.remove('is-here');
      tab.classList.add('is-here');
    };
    on('#section-2', () => {
      go($('#section-2'));
      swap('#start', '#list');
      $('#path-1').hidden = false;
    });
    on('#add', () => {
      $('#form').hidden = false;
    });
    on('#create', () => {
      $('#form').hidden = true;
      swap('#tools', '#connection');
      $('#path-2').hidden = false;
    });
    on('#copy', () => {
      $('#copied').style.visibility = 'visible';
    });
    on('#tab-1', () => {
      go($('#tab-1'));
      swap('#configuration', '#access');
    });
    on('#edit', () => {
      $('#choice').hidden = false;
    });
    on('#page-0', () => $('#page-0').classList.add('is-on'));
    on('#save', () => {
      $('#choice').hidden = true;
      swap('#none', '#given');
    });
  });
  const film = new Recording(page, { x: 0, y: 0, width: 800, height: 450 });
  await film.draw();
  await film.hold(600);
  for (const [id, ms] of [
    ['#section-2', 800],
    ['#add', 500],
    ['#create', 1000],
    ['#copy', 1300],
    ['#tab-1', 900],
    ['#edit', 700],
    ['#page-0', 600],
    ['#save', 2600],
  ]) {
    await film.click(page.locator(id));
    await film.hold(ms);
    if (id === '#add') {
      for (const letter of 'Foldship') {
        await page.evaluate(letter => {
          document.querySelector('#name').textContent += letter;
        }, letter);
        await film.hold(80);
      }
      await film.hold(500);
    }
  }
  film.save(webp(`notion-connect${languages[language]}`), 960);
}

async function take(browser, language, files) {
  const suffix = languages[language];
  const demo = JSON.parse(run('--demo', language, files));
  const context = await browser.newContext({
    viewport: { width: 1280, height: 760 },
    deviceScaleFactor: 2,
    colorScheme: 'light',
  });
  // The version would be old soon, and the messages cover the settings.
  await context.addInitScript(() =>
    document.addEventListener('DOMContentLoaded', () => {
      const style = document.createElement('style');
      style.textContent =
        '.foldship-brand span, #foldship-toast { display: none !important }';
      document.head.append(style);
    })
  );
  context.setDefaultNavigationTimeout(90000); // The first page takes longest.
  const page = await context.newPage();
  await page.goto(`${site}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'admin');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  // From an empty site to a finished sync.
  await page.goto(`${site}/wp-admin/admin.php?page=foldship`);
  await page.waitForSelector('#foldship-setup:not([hidden])');
  await pause(800);
  const area = async () => {
    const box = await page.locator('#foldship-app').boundingBox();
    return {
      x: Math.ceil(box.x),
      y: Math.max(0, Math.ceil(box.y)),
      width: Math.floor(box.width),
      height: 660,
    };
  };
  const setup = new Recording(page, await area());
  const steps = [];
  const keep = async () =>
    steps.push(await page.screenshot({ clip: setup.clip }));
  await keep();
  await setup.draw();
  await setup.hold(900);
  await setup.click(page.locator('#foldship-setup-key'));
  await setup.hold(250);
  await page.fill('#foldship-setup-key', demo.key);
  const source = page
    .locator('#foldship-setup-sources .foldship-source')
    .first();
  await source.waitFor();
  await keep();
  await setup.hold(900);
  await setup.click(source);
  await keep();
  await setup.hold(700);
  await setup.click(page.locator('#foldship-setup-start'));
  const sync = steps.length;
  await setup.watch(async () => {
    await keep();
    return page.isVisible('#foldship-status[data-result=completed]');
  });
  await setup.play(6, 80);
  await setup.hold(3200);
  setup.save(webp(`demo-setup${suffix}`), 1200);
  await page.evaluate(() => document.getElementById('demo-pointer').remove());

  await page.reload();
  await page.waitForSelector('#foldship-status[data-result=completed]');
  await pause(300);
  const overview = await page.screenshot({ clip: await area() });
  // The steps of the setup, and of the sync as many as can be seen in a second.
  const syncing = steps.splice(sync);
  for (let at = 0; at < 6; at += 1)
    steps.push(syncing[Math.round((at * (syncing.length - 1)) / 5)]);
  steps.push(overview, overview);
  await still(`settings-overview${suffix}.png`, overview);
  await page.click('#foldship-tab-connection');
  await pause(300);
  const connection = await page.screenshot({ clip: await area() });
  await still(`settings-connection${suffix}.png`, connection);
  await page.click('#foldship-tab-mapping');
  await page.waitForFunction(() =>
    document.querySelector('.foldship-mapping:has(#status_publish) .is-matched')
  );
  await page.evaluate(() =>
    document
      .getElementById('status_publish')
      .closest('section')
      .scrollIntoView({ block: 'center' })
  );
  await pause(300);
  await still(
    `settings-fields${suffix}.png`,
    await page.screenshot({ clip: await area() })
  );

  // The webhook connects by itself. A real site has a public address with HTTPS.
  await page.click('#foldship-tab-sync');
  await page.setViewportSize({ width: 1280, height: 640 });
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await pause(300);
  const webhook = await page.inputValue('#webhook_url');
  await page.evaluate(
    address => {
      document.getElementById('webhook_url').value = address;
      document
        .querySelector('#webhook_url')
        .closest('li')
        .querySelector('.is-warning')
        ?.remove();
    },
    webhook.replace(/^.*(?=\/foldship\/v1)/, 'https://example.com/wp-json')
  );
  const live = new Recording(page, { ...(await area()), y: 32, height: 608 });
  await live.draw();
  await live.hold(900);
  await live.click(page.locator('#webhook_enabled'));
  await live.play(5, 60);
  const distance = await page
    .locator('#foldship-webhook')
    .evaluate(node => node.getBoundingClientRect().top - 250);
  for (let step = 0; step < 10; step += 1) {
    await page.evaluate(by => window.scrollBy(0, by), distance / 10);
    await live.hold(40);
  }
  await live.hold(1500);
  await page.request.post(webhook, {
    data: { verification_token: 'secret_7Qm2xVbTq9LrKe4WzN8sYpHd' },
  });
  await live.watch(
    async () => (await page.inputValue('#verification_token')) !== '',
    200
  );
  await live.play(5, 60);
  await live.hold(2600);
  live.save(webp(`demo-webhook${suffix}`), 1200);
  await page.addStyleTag({
    content: '#demo-pointer { display: none !important }',
  });
  const connected = await page.screenshot({ clip: live.clip });
  await page.setViewportSize({ width: 1280, height: 760 });

  // The published pages. Themes differ in width; this one is a little wider than the default.
  const links = JSON.parse(
    run('--links', demo.ids.guide, demo.ids.log, demo.ids.all)
  );
  run('--export', language);
  const reader = await browser.newContext({
    viewport: { width: 1280, height: 900 },
    deviceScaleFactor: 2,
    colorScheme: 'light',
  });
  const visit = async link => {
    const post = await reader.newPage();
    await post.goto(link, { waitUntil: 'load' });
    await post.addStyleTag({
      content:
        ':root, body { --wp--style--global--content-size: 860px !important } .wp-block-search, body::before { display: none !important }',
    });
    await settle(post);
    return post;
  };
  const article = await visit(links[0]);
  const plan = await visit(links[1]);
  const published = await article.screenshot({
    fullPage: true,
    clip: { x: 0, y: 130, width: 1280, height: 1800 },
  });
  await still(`published-page${suffix}.webp`, published, 1600);

  const database = plan.locator('.notion-database').first();
  const tabs = database.getByRole('tab');
  await database.evaluate(node =>
    window.scrollTo(0, node.getBoundingClientRect().top + window.scrollY - 24)
  );
  await pause(200);
  const place = await database.boundingBox();
  const board = await plan.screenshot({
    clip: { x: 0, y: 0, width: 1280, height: 760 },
  });
  const views = new Recording(plan, {
    x: Math.floor(place.x - 24),
    y: 0,
    width: Math.ceil(place.width + 48),
    height: 620,
  });
  await views.draw();
  await views.hold(1500);
  for (const index of [1, 2, 3, 4, 6, 9]) {
    await views.click(tabs.nth(index));
    await pause(350);
    await views.hold(1700);
  }
  views.save(webp(`demo-views${suffix}`), 1200);

  const canvas = await context.newPage();
  const compose = async (name, windows, options) => {
    await canvas.setViewportSize({
      width: options.width,
      height: options.height,
    });
    await canvas.setContent(composition(windows, options));
    await still(
      name,
      await canvas.screenshot(),
      options.width * (options.scale || 1.6)
    );
  };
  // The window is cut off at the right, so the menu would be as well.
  await article.addStyleTag({
    content: '.wp-block-navigation { visibility: hidden }',
  });
  const top = await article.screenshot({
    clip: { x: 0, y: 0, width: 1280, height: 1000 },
  });
  const stage = await context.newPage();
  await connecting(stage, language);
  if (language === 'en') {
    await compose(
      'social-preview.png',
      [{ image: top, style: 'left: 640px; top: 70px; width: 720px' }],
      {
        width: 1280,
        height: 640,
        scale: 1,
        title: 'Foldship',
        text: 'Write in Notion.<br>Publish on WordPress.',
      }
    );

    fs.mkdirSync(path.join(images, directory), { recursive: true });
    fs.copyFileSync(
      path.join(root, 'assets/icon.svg'),
      path.join(images, directory, 'icon.svg')
    );
    await canvas.setViewportSize({ width: 256, height: 256 });
    await canvas.setContent(
      `<body style="margin:0"><style>svg{display:block;width:256px}</style>${fs.readFileSync(path.join(root, 'assets/icon.svg'), 'utf8')}`
    );
    const icon = await canvas.screenshot({ omitBackground: true });
    for (const size of [128, 256])
      await still(`${directory}/icon-${size}x${size}.png`, icon, size);
    for (const scale of [1, 2]) {
      await compose(
        `${directory}/banner-${772 * scale}x${250 * scale}.png`,
        [{ image: top, style: 'left: 400px; top: 34px; width: 420px' }],
        {
          width: 772,
          height: 250,
          scale,
          title: 'Foldship',
          text: 'Write in Notion.<br>Publish on WordPress.',
          header: 'zoom: .5; top: 116px',
        }
      );
    }
    const screenshots = [connection, overview, board, published, connected];
    for (const [index, image] of screenshots.entries())
      await still(`${directory}/screenshot-${index + 1}.png`, image, 1600);
  }
  const recorded = films && {
    setup: steps,
    views: {
      '16x9': await switching(reader, links[2], 1280, 546),
      '9x16': await switching(reader, links[2], 648, 912),
    },
    report: report(demo.ids.guide),
  };
  await reader.close();
  await context.close();
  return [links[2], recorded];
}

/** The database with all views, one after the other, and a search in the table. */
async function switching(context, post, width, height) {
  const page = await context.newPage();
  await page.setViewportSize({ width, height: height + 40 });
  await page.goto(post, { waitUntil: 'load' });
  const wide = Math.min(1100, width - 48);
  await page.addStyleTag({
    content: `:root, body { --wp--style--global--content-size: ${wide}px !important } html { scroll-behavior: auto !important } .wp-block-search, body::before { display: none !important }`,
  });
  await settle(page);
  const database = page.locator(
    '.entry-content .notion-database:has(> .notion-tabs)'
  );
  const shots = [];
  const shoot = async () => {
    await database.evaluate(node =>
      window.scrollTo(0, node.getBoundingClientRect().top + window.scrollY - 24)
    );
    await pause(600);
    shots.push(
      await page.screenshot({
        clip: {
          x: Math.round((page.viewportSize().width - wide) / 2) - 24,
          y: 0,
          width: wide + 48,
          height,
        },
      })
    );
  };
  for (const index of [0, 1, 4, 5, 6, 8, 2]) {
    await database.getByRole('tab').nth(index).click();
    await shoot();
  }
  const search = database.locator('input[type=search]:visible');
  for (const text of language === 'en' ? ['pa', 'page'] : ['号', '号 ']) {
    await search.fill(text);
    await shoot();
  }
  shots.push(shots.at(-1));
  await page.close();
  return shots;
}

/** What an assistant gets when it publishes a page and checks it, without what differs on each site. */
function report(page) {
  const [published, checked] = JSON.parse(run('--publish', page));
  if (!checked.ok) throw new Error(JSON.stringify(checked));
  const url = address => address.replace(site, 'https://example.com');
  return {
    title: published.title,
    publish: `status: ${published.status}\nerrors: ${JSON.stringify(published.errors)}\nurl: ${url(published.url)}`,
    check: `ok: ${checked.ok}\nproblems: ${JSON.stringify(checked.problems)}`,
  };
}

/** The film at the top of the README, and a picture from it for those who want no motion. Then the films for other websites. */
async function hero(studio, language, [post, recorded]) {
  // The full browser, because the small one shows no PDF. The scale reaches the frames of other websites.
  const browser = await chromium.launch({
    channel: 'chromium',
    args: ['--force-device-scale-factor=2'],
    proxy: process.env.HTTPS_PROXY && {
      server: process.env.HTTPS_PROXY,
      bypass: new URL(site).hostname,
    },
  });
  try {
    const shots = await Promise.all([
      capture(browser, language),
      capture(browser, language, post),
    ]);
    const icon = fs.readFileSync(path.join(root, 'assets/icon.svg'), 'utf8');
    const name = `hero${languages[language]}`;
    const last = await film(
      studio,
      language,
      shots,
      icon,
      path.join(images, name)
    );
    await still(`hero-still${languages[language]}.webp`, last, 1120);
    if (films) {
      const [notion, wordpress] = shots;
      await promo(
        studio,
        language,
        { ...recorded, notion, site: wordpress, icon },
        films
      );
    }
  } finally {
    await browser.close();
  }
}

(async () => {
  const files = fs.mkdtempSync(path.join(os.tmpdir(), 'foldship-files-'));
  execFileSync(process.execPath, [
    path.join(__dirname, 'demo-files.js'),
    files,
  ]);
  const browser = await chromium.launch();
  try {
    await hero(browser, language, await take(browser, language, files));
  } finally {
    fs.rmSync(files, { recursive: true });
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
