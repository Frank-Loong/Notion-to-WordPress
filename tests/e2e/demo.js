#!/usr/bin/env node
/**
 * The pictures of the documentation, taken from the real plugin in English and Chinese,
 * and those for WordPress.org, in the folder .wordpress-org next to them.
 *
 *   tests/e2e/run.sh --demo images
 *
 * which runs this once for each language, at the same time.
 *
 * Needs what browser.js needs, and ffmpeg with WebP. The content is in demo-content.php.
 */
'use strict';

const { execFileSync } = require('child_process');
const fs = require('fs');
const { boat, waves } = require('./demo-files.js');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright');

const site = process.env.FOLDSHIP_TEST_BASE_URL;
const root = path.resolve(__dirname, '../..');
const images = path.resolve(process.argv[2] || 'images');
const directory = '../.wordpress-org';
const language = process.argv[3];
const languages = { en: '', zh: '-zh_CN' };
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));

/** A film, frame by frame, with a drawn pointer. */
class Recording {
  constructor(page, clip) {
    this.page = page;
    this.clip = clip;
    this.frames = [];
    this.pointer = {
      x: clip.x + clip.width * 0.6,
      y: clip.y + clip.height * 0.75,
    };
  }

  async draw(scale = 1) {
    await this.page.evaluate(
      ({ x, y, size }) => {
        let pointer = document.getElementById('demo-pointer');
        if (!pointer) {
          pointer = document.createElement('div');
          pointer.id = 'demo-pointer';
          pointer.innerHTML =
            '<svg width="24" height="24" viewBox="0 0 24 24"><path d="M5 2.5v17l4.6-4.4 2.9 6.7 3-1.3-2.9-6.5h6.4Z" fill="#111" stroke="#fff" stroke-width="1.5" stroke-linejoin="round"/></svg>';
          pointer.style.cssText =
            'position:fixed;left:0;top:0;z-index:999999;pointer-events:none;transform-origin:0 0';
          document.body.append(pointer);
        }
        pointer.style.transform = `translate(${x - 5}px, ${y - 2}px) scale(${size})`;
      },
      { ...this.pointer, size: scale }
    );
  }

  async hold(ms) {
    this.frames.push({
      image: await this.page.screenshot({
        clip: this.clip,
        animations: 'allow',
      }),
      ms,
    });
  }

  /** Real time, for example while a sync is running. */
  async watch(until, ms = 90) {
    while (!(await until())) await this.hold(ms);
  }

  async play(count, ms = 40) {
    for (let index = 0; index < count; index += 1) await this.hold(ms);
  }

  async click(target) {
    const box = await target.boundingBox();
    const from = { ...this.pointer };
    const to = {
      x: box.x + Math.min(box.width / 2, 160),
      y: box.y + box.height / 2,
    };
    for (let step = 1; step <= 9; step += 1) {
      const eased = 0.5 - Math.cos((step / 9) * Math.PI) / 2;
      this.pointer = {
        x: from.x + (to.x - from.x) * eased,
        y: from.y + (to.y - from.y) * eased,
      };
      await this.page.mouse.move(this.pointer.x, this.pointer.y);
      await this.draw();
      await this.hold(35);
    }
    await this.draw(0.82);
    await this.hold(70);
    await this.draw();
    await target.click();
  }

  save(name, width, quality = 80) {
    const folder = fs.mkdtempSync(path.join(os.tmpdir(), 'foldship-demo-'));
    const list = this.frames.map(({ image, ms }, index) => {
      fs.writeFileSync(path.join(folder, `${index}.png`), image);
      return `file '${index}.png'\nduration ${ms / 1000}`;
    });
    fs.writeFileSync(
      path.join(folder, 'list.txt'),
      `${list.join('\n')}\nfile '${this.frames.length - 1}.png'\n`
    );
    const file = path.join(images, `${name}.webp`);
    execFileSync('ffmpeg', [
      '-y',
      '-v',
      'error',
      '-f',
      'concat',
      '-i',
      path.join(folder, 'list.txt'),
      '-vf',
      `scale=${width}:-2:flags=lanczos`,
      '-fps_mode',
      'vfr',
      '-c:v',
      'libwebp_anim',
      '-quality',
      String(quality),
      '-compression_level',
      '5',
      '-loop',
      '0',
      file,
    ]);
    fs.rmSync(folder, { recursive: true });
    console.log(
      `${name}.webp  ${this.frames.length} frames, ${Math.round(fs.statSync(file).size / 1024)} KB`
    );
  }
}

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
    title: 'First voyage',
    category: 'Logbook',
    text: 'We launched our first paper boat today.',
    note: 'It floats! The ducks look worried.',
    image: 'The crew, just before departure',
    fleet: 'The fleet',
    form: 'New integration',
    name: 'Name',
    type: 'Type',
    internal: 'Internal',
    create: 'Create',
    secret: 'Internal integration secret',
    copy: 'Copy',
    copied: 'Copied',
    content: 'Read content',
    page: 'Paper Boat',
    rows: [
      'A field guide to paper boats',
      'The launch log',
      'Forty minutes on the pond',
    ],
    menu: ['Copy link', 'Move to', 'Import', 'Connections'],
    add: 'Add connection',
    done: 'Foldship can read this database',
  },
  zh: {
    title: '首航',
    category: '航海日志',
    text: '今天，我们的第一只纸船下水了。',
    note: '浮起来了！鸭子们有点担心。',
    image: '出发前的全体船员',
    fleet: '船队',
    form: '新建集成',
    name: '名称',
    type: '类型',
    internal: '内部',
    create: '创建',
    secret: '内部集成密钥',
    copy: '复制',
    copied: '已复制',
    content: '读取内容',
    page: '纸船笔记',
    rows: ['纸船折法指南', '下水记录', '池塘上的四十分钟'],
    menu: ['拷贝链接', '移动到', '导入', '连接'],
    add: '添加连接',
    done: 'Foldship 现在可以读取这个数据库',
  },
};
const fonts = 'Inter, "Noto Sans CJK SC", "Helvetica Neue", sans-serif';

/**
 * Someone writes on the left, a boat brings it over, and the real post on the right changes.
 *
 * @param {Buffer[]} posts The real post after each of the three syncs, and before them.
 */
async function voyage(page, language, posts, files) {
  const say = words[language];
  const picture = name =>
    `data:image/jpeg;base64,${fs.readFileSync(path.join(files, name)).toString('base64')}`;
  await page.setViewportSize({ width: 1280, height: 720 });
  await page.setContent(`<!doctype html><style>
    * { box-sizing: border-box; }
    body { margin: 0; width: 1280px; height: 720px; overflow: hidden; position: relative; font-family: ${fonts}; background: linear-gradient(#ffd9c9, #fff0e4 78%); }
    .window { position: absolute; top: 40px; width: 560px; height: 560px; border-radius: 14px; overflow: hidden; background: #fff; box-shadow: 0 26px 60px rgb(120 40 20 / 24%), 0 3px 12px rgb(120 40 20 / 12%); }
    .bar { height: 38px; display: flex; align-items: center; justify-content: center; font-size: 15px; font-weight: 600; color: #6b625e; background: #f7f4f2; border-bottom: 1px solid #ece7e4; }
    .bar i { position: absolute; top: 14px; left: 16px; width: 10px; height: 10px; border-radius: 50%; background: #dcd5d1; } .bar i + i { left: 32px } .bar i + i + i { left: 48px }
    #site img { position: absolute; top: 38px; left: 0; width: 100%; }
    #editor main { padding: 34px 44px; color: #37352f; font-size: 19px; line-height: 1.5; }
    h1 { margin: 0 0 14px; font-size: 38px; line-height: 1.2; } main > * { margin: 0 0 14px; }
    .note { display: flex; gap: 10px; padding: 13px 15px; border-radius: 6px; background: #e7f3f8; }
    figure { margin: 0; } figure img { display: block; width: 100%; height: 190px; object-fit: cover; border-radius: 4px; }
    figcaption { font-size: 15px; color: #787774; margin-top: 5px; }
    .cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; } .cards div { border: 1px solid #e6e3e0; border-radius: 8px; overflow: hidden; font-size: 13px; padding-bottom: 7px; } .cards img { display: block; width: 100%; height: 58px; object-fit: cover; margin-bottom: 6px; } .cards span { padding-left: 9px; }
    b.caret { display: inline-block; width: 2px; height: 1.15em; margin-left: 1px; background: #ea3f2b; vertical-align: -0.2em; }
    svg { position: absolute; left: 0; bottom: 0; }
  </style>
  <div class="window" id="editor" style="left: 50px"><div class="bar"><i></i><i></i><i></i>Notion</div><main></main></div>
  <div class="window" id="site" style="right: 50px"><div class="bar"><i></i><i></i><i></i>WordPress</div>${posts.map(post => `<img src="data:image/png;base64,${post.toString('base64')}">`).join('')}</div>
  <svg width="1280" height="150" viewBox="0 675 1600 187.5"></svg>`);
  const film = new Recording(page, { x: 0, y: 0, width: 1280, height: 720 });
  const state = {
    text: say.text,
    note: null,
    image: 0,
    fleet: 0,
    caret: 'text',
    boat: -0.2,
    post: 0,
    next: 0,
  };
  let time = 0;
  const show = async (ms = 50) => {
    const turn = (time / 4000) * 2 * Math.PI;
    time += ms;
    const at = -60 + 1720 * state.boat;
    const sea =
      waves(728, 7, 4, '#7fbdd3', turn) +
      boat(
        at,
        774 + 5 * Math.sin(2 * turn),
        140,
        undefined,
        4 * Math.cos(2 * turn)
      ) +
      waves(757, 9, 3, '#2e80aa', -turn);
    await page.evaluate(
      ({ state, say, sea, photos }) => {
        const caret = name =>
          state.caret === name ? '<b class="caret"></b>' : '';
        document.querySelector('svg').innerHTML = sea;
        document.querySelector('main').innerHTML =
          `<h1>${say.title}</h1><p>${state.text}${caret('text')}</p>` +
          (state.note === null
            ? ''
            : `<div class="note"><span>⛵</span><span>${state.note}${caret('note')}</span></div>`) +
          (state.image
            ? `<figure style="opacity:${state.image};transform:translateY(${(1 - state.image) * 18}px)"><img src="${photos[0]}" style="${state.fleet ? 'height:110px' : ''}">${state.fleet ? '' : `<figcaption>${say.image}</figcaption>`}</figure>`
            : '') +
          (state.fleet
            ? `<div style="opacity:${state.fleet}"><strong>${say.fleet}</strong><div class="cards" style="margin-top:8px">${photos
                .slice(1)
                .map(
                  (photo, index) =>
                    `<div><img src="${photo}"><span>${say.boats[index]}</span></div>`
                )
                .join('')}</div></div>`
            : '');
        document.querySelectorAll('#site img').forEach((image, index) => {
          image.style.opacity =
            index <= state.post ? 1 : index === state.post + 1 ? state.next : 0;
        });
      },
      {
        state,
        say: { ...say, boats: posts.boats },
        sea,
        photos: ['harbour.jpg', 'rain.jpg', 'sea.jpg', 'forest.jpg'].map(
          picture
        ),
      }
    );
    await film.hold(ms);
  };
  const wait = async ms => {
    for (let rest = ms; rest > 0; rest -= 100) await show(100);
  };
  const appear = async name => {
    for (let step = 1; step <= 5; step += 1) {
      state[name] = step / 5;
      await show();
    }
  };
  const sail = async () => {
    state.caret = '';
    for (let step = 0; step <= 22; step += 1) {
      state.boat = 0.5 - Math.cos((step / 22) * Math.PI) / 2;
      state.next = Math.min(1, Math.max(0, (step - 13) / 3));
      await show();
    }
    Object.assign(state, { boat: -0.2, post: state.post + 1, next: 0 });
  };
  await wait(700);
  state.note = '';
  state.caret = 'note';
  const pace = language === 'zh' ? 1 : 2;
  for (let length = 1; length <= say.note.length; length += pace) {
    state.note = say.note.slice(0, length + pace - 1);
    await show(60);
  }
  await sail();
  await wait(700);
  await appear('image');
  await wait(200);
  await sail();
  await wait(700);
  await appear('fleet');
  await wait(200);
  await sail();
  await wait(2600);
  film.save(`hero${languages[language]}`, 1280);
  const last = film.frames.at(-1).image;
  await still(`hero-still${languages[language]}.webp`, last, 1280);
  return last;
}

/** What to click in Notion, redrawn in a simple way: create an integration, and connect the database. */
async function connecting(page, language) {
  const say = words[language];
  await page.setViewportSize({ width: 960, height: 540 });
  await page.setContent(`<!doctype html><style>
    * { box-sizing: border-box; }
    body { margin: 0; width: 960px; height: 540px; overflow: hidden; display: grid; place-items: center; font: 17px/1.5 ${fonts}; color: #37352f; background: linear-gradient(#ffd9c9, #fff0e4); }
    body > section { width: 700px; height: 420px; padding: 34px 44px; border-radius: 14px; background: #fff; box-shadow: 0 26px 60px rgb(120 40 20 / 22%); position: relative; }
    section[hidden], [hidden] { display: none !important; }
    h1 { margin: 0 0 20px; font-size: 27px; } label { display: block; margin-bottom: 15px; color: #787774; font-size: 15px; }
    .field { display: flex; align-items: center; height: 44px; padding: 0 13px; margin-top: 5px; border: 1px solid #dcd8d5; border-radius: 8px; color: #37352f; font-size: 17px; }
    button { font: inherit; font-weight: 600; height: 42px; padding: 0 20px; border: 0; border-radius: 8px; color: #fff; background: #2383e2; }
    .field button { margin: 0 -9px 0 auto; height: 32px; padding: 0 13px; font-size: 15px; }
    .row { padding: 12px 2px; border-top: 1px solid #ece9e6; } .row::before { content: "⛵"; margin-right: 10px; }
    .dots { position: absolute; top: 30px; right: 36px; height: 34px; padding: 0 11px; color: #5f5e5b; background: none; letter-spacing: 1px; font-size: 21px; line-height: 20px; }
    .menu { position: absolute; top: 70px; right: 36px; width: 230px; padding: 6px; border-radius: 10px; background: #fff; box-shadow: 0 10px 34px rgb(0 0 0 / 18%), 0 0 0 1px rgb(0 0 0 / 6%); }
    .menu div { padding: 8px 12px; border-radius: 6px; } .menu .last { display: flex; justify-content: space-between; } .menu .last::after { content: "›"; color: #9b9a97; }
    .menu .app { display: flex; align-items: center; gap: 9px; } .menu .app svg { width: 24px; height: 24px; }
    .menu small { display: block; padding: 7px 12px 2px; color: #787774; }
    .hover { background: #f1efed; } .ok { position: absolute; left: 44px; bottom: 30px; color: #2d7a4b; font-weight: 600; }
  </style>
  <section id="one"><h1>${say.form}</h1><label>${say.name}<span class="field">Foldship</span></label><label>${say.type}<span class="field">${say.internal}</span></label><button id="create" style="margin-top:10px">${say.create}</button></section>
  <section id="two" hidden><h1>Foldship</h1><label>${say.secret}<span class="field">ntn_••••••••••••••••••••<button id="copy">${say.copy}</button></span></label><label style="margin-top:26px;color:inherit;font-size:17px">✅ ${say.content}</label></section>
  <section id="three" hidden><h1>⛵ ${say.page}</h1><button class="dots" id="dots">•••</button>${say.rows.map(row => `<div class="row">${row}</div>`).join('')}
    <div class="menu" id="menu" hidden>${say.menu.map((item, index) => `<div ${index === 3 ? 'class="last" id="connections"' : ''}>${item}</div>`).join('')}</div>
    <div class="menu" id="apps" style="right:272px;top:150px" hidden><small>${say.add}</small><div class="app" id="app">${fs.readFileSync(path.join(root, 'assets/icon.svg'), 'utf8')}Foldship</div></div>
    <div class="ok" hidden>✓ ${say.done}</div></section>`);
  await page.evaluate(copied => {
    const $ = selector => document.querySelector(selector);
    const on = (id, action) => $(id).addEventListener('click', action);
    const swap = (from, to) => {
      $(from).hidden = true;
      $(to).hidden = false;
    };
    on('#create', () => swap('#one', '#two'));
    on('#copy', () => {
      $('#copy').textContent = `✓ ${copied}`;
    });
    on('#dots', () => {
      $('#menu').hidden = false;
    });
    on('#connections', () => {
      $('#connections').classList.add('hover');
      $('#apps').hidden = false;
    });
    on('#app', () => {
      $('#menu').hidden = $('#apps').hidden = true;
      $('.ok').hidden = false;
    });
    window.next = () => swap('#two', '#three');
  }, say.copied);
  const film = new Recording(page, { x: 0, y: 0, width: 960, height: 540 });
  await film.draw();
  await film.hold(1200);
  for (const [id, ms] of [
    ['#create', 900],
    ['#copy', 1300],
    ['#dots', 700],
    ['#connections', 800],
    ['#app', 2600],
  ]) {
    await film.click(page.locator(id));
    await film.hold(ms);
    if (id === '#copy') {
      await page.evaluate(() => window.next());
      await film.hold(1000);
    }
  }
  film.save(`notion-connect${languages[language]}`, 960);
}

async function take(browser, language, files) {
  const suffix = languages[language];
  const demo = JSON.parse(run('--demo', language, files));
  const context = await browser.newContext({
    viewport: { width: 1280, height: 760 },
    deviceScaleFactor: 2,
    colorScheme: 'light',
  });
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
  await page.addStyleTag({
    content: '#foldship-toast { display: none !important }',
  });
  const setup = new Recording(page, await area());
  await setup.draw();
  await setup.hold(900);
  await setup.click(page.locator('#foldship-setup-key'));
  await setup.hold(250);
  await page.fill('#foldship-setup-key', demo.key);
  const source = page
    .locator('#foldship-setup-sources .foldship-source')
    .first();
  await source.waitFor();
  await setup.hold(900);
  await setup.click(source);
  await setup.hold(700);
  await setup.click(page.locator('#foldship-setup-start'));
  await setup.watch(() =>
    page.isVisible('#foldship-status[data-result=completed]')
  );
  await setup.play(6, 80);
  await setup.hold(3200);
  setup.save(`demo-setup${suffix}`, 1200);
  await page.evaluate(() => document.getElementById('demo-pointer').remove());

  await page.reload();
  await page.waitForSelector('#foldship-status[data-result=completed]');
  await pause(300);
  const overview = await page.screenshot({ clip: await area() });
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
  live.save(`demo-webhook${suffix}`, 1200);
  await page.addStyleTag({
    content: '#demo-pointer, #foldship-toast { display: none !important }',
  });
  const connected = await page.screenshot({ clip: live.clip });
  await page.setViewportSize({ width: 1280, height: 760 });

  // The published pages. Themes differ in width; this one is a little wider than the default.
  const links = JSON.parse(run('--links', demo.ids.guide, demo.ids.log));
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
  views.save(`demo-views${suffix}`, 1200);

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
  const top = await article.screenshot({
    clip: { x: 0, y: 0, width: 1280, height: 1000 },
  });
  const phone = await browser.newContext({
    viewport: { width: 560, height: 522 },
    deviceScaleFactor: 2,
    colorScheme: 'light',
  });
  const posts = [];
  for (const scene of [0, 1, 2, 3]) {
    const { link, boats } = JSON.parse(
      run('--scene', language, String(scene), JSON.stringify(words[language]))
    );
    const post = await phone.newPage();
    await post.goto(link, { waitUntil: 'load' });
    await post.addStyleTag({
      content:
        'header.wp-block-template-part, .wp-block-search, body::before { display: none !important } footer.wp-block-template-part { display: none !important } main { margin-top: 0 !important }',
    });
    // What the theme puts below the text would only jump around.
    await post.evaluate(() => {
      for (
        let node = document.querySelector('.entry-content');
        node.tagName !== 'MAIN';
        node = node.parentElement
      ) {
        for (
          let next = node.nextElementSibling;
          next;
          next = next.nextElementSibling
        )
          next.style.display = 'none';
      }
    });
    await settle(post);
    if (scene === 3)
      await post
        .locator('.notion-database')
        .evaluate(node =>
          window.scrollTo(
            0,
            node.getBoundingClientRect().top + window.scrollY - 190
          )
        );
    await pause(200);
    posts.push(await post.screenshot());
    posts.boats = boats;
    await post.close();
  }
  await phone.close();
  const stage = await context.newPage();
  await voyage(stage, language, posts, files);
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
  await reader.close();
  await context.close();
}

(async () => {
  const files = fs.mkdtempSync(path.join(os.tmpdir(), 'foldship-files-'));
  execFileSync(process.execPath, [
    path.join(__dirname, 'demo-files.js'),
    files,
  ]);
  const browser = await chromium.launch();
  try {
    await take(browser, language, files);
  } finally {
    fs.rmSync(files, { recursive: true });
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
