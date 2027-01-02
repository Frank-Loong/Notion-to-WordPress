/**
 * The film at the top of the README: the article with every kind of block, in the real Notion on
 * the left and in the real WordPress on the right, while a boat brings one part after the other.
 *
 * Used by demo.js. Needs the Internet, because Notion, the map and the videos come from there.
 */
'use strict';

const { execFile } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { promisify } = require('util');
const { boat, waves } = require('./demo-files.js');

const run = promisify(execFile);
const size = { width: 580, height: 500 };
/** Frames in a second, and how many seconds it takes to get to the next part. */
const rate = 60;
const move = 0.55;
const words = {
  en: {
    notion: 'https://frankloong.notion.site/4487544376be817d8c11e95cff526456',
    database: '44975443-76be-814e-9c04-dc7109502cda',
    end: count => `${count} kinds of content. One click.`,
  },
  zh: {
    notion: 'https://frankloong.notion.site/4487544376be818c869ff088c7cba625',
    database: '44975443-76be-8162-97ae-efb62186a08c',
    end: count => `${count} 种内容，一键同步`,
  },
};

/**
 * Each part: where it begins, in both languages or as selectors for Notion and WordPress, and what
 * is in it. A part without a list is the view of that name in the database.
 */
const parts = [
  [
    { en: 'Text', zh: '文字' },
    {
      en: 'Rich text|Inline math|Mentions|Colors|Quotes|Callouts',
      zh: '文字样式|行内公式|提及|颜色|引用|标注',
    },
  ],
  [
    { en: 'Heading 1', zh: '一级标题' },
    { en: 'Headings 1–4|Divider', zh: '一至四级标题|分割线' },
  ],
  [
    { en: 'Lists', zh: '列表' },
    {
      en: 'Bulleted lists|Numbered lists|To-dos|Toggles|Toggle headings',
      zh: '项目符号|编号列表|待办|折叠列表|折叠标题',
    },
  ],
  [
    { en: 'Layout', zh: '布局' },
    {
      en: 'Columns|Tabs|Synced blocks',
      zh: '分栏|标签页|同步块',
    },
  ],
  [
    ['.notion-table-block', '.entry-content > .notion-table-wrap'],
    { en: 'Tables', zh: '表格' },
  ],
  [
    { en: 'Code, math, and diagrams', zh: '代码、公式和图表' },
    { en: 'Code|Equations|Chemistry', zh: '代码|公式|化学式' },
  ],
  [
    ['.notion-code-block', '.mermaid'],
    { en: 'Mermaid diagrams', zh: 'Mermaid 图表' },
  ],
  [
    { en: 'Pictures and files', zh: '图片和文件' },
    { en: 'Images|Video|Audio|Files', zh: '图片|视频|音频|文件' },
  ],
  [['.notion-pdf-block', '.notion-pdf'], { en: 'PDF', zh: 'PDF' }],
  [
    { en: 'Links and embeds', zh: '链接和嵌入' },
    {
      en: 'Bookmarks|Embeds|HTML files',
      zh: '书签|嵌入|HTML 文件',
    },
  ],
  [['.notion-video-block', '.notion-video'], { en: 'YouTube', zh: 'YouTube' }],
  [
    ['.notion-embed-block', '.notion-embed'],
    { en: 'Spotify|Page links|Subpages', zh: 'Spotify|页面链接|子页面' },
  ],
  [{ en: 'Gallery', zh: '画廊' }],
  [{ en: 'Board', zh: '看板' }],
  [{ en: 'Table', zh: '表格' }],
  [{ en: 'List', zh: '列表' }],
  [{ en: 'Calendar', zh: '日历' }],
  [{ en: 'Timeline', zh: '时间线' }],
  [{ en: 'Chart', zh: '图表' }],
  [{ en: 'Map', zh: '地图' }],
  [{ en: 'Dashboard', zh: '仪表盘' }],
  [
    { en: 'Every kind of property', zh: '各种属性' },
    { en: '16 kinds of properties', zh: '16 种属性' },
  ],
];
const view = { en: 'view', zh: '视图' };

/** Picks a view of the database. Notion keeps those that do not fit its tab bar in a menu. */
async function pick(page, database, name) {
  const tab = database.getByRole('tab', { name, exact: true });
  if (await tab.count()) {
    // A press on the view that is shown already opens its menu.
    if ((await tab.getAttribute('aria-selected')) !== 'true') await tab.click();
    return;
  }
  await database.getByRole('button', { name: /\d+ more|其他 \d+ 个/ }).click();
  await page.getByRole('dialog').getByText(name, { exact: true }).click();
}

/** Both windows show the same part. Adds the pictures of one side that are missing. */
async function collect(page, side, language, shots) {
  const { left, width, color } = await page
    .locator('.notion-page-content [data-block-id], .entry-content > *')
    .first()
    .evaluate(node => {
      const box = node.getBoundingClientRect();
      const { backgroundColor } = getComputedStyle(document.body);
      return { left: box.left, width: box.width, color: backgroundColor };
    });
  // The database with all the views: its block in Notion, the first with tabs in the post.
  const block = side
    ? '.entry-content .notion-database:has(> .notion-tabs)'
    : `[data-block-id="${words[language].database}"].notion-collection_view-block`;
  const targets = parts.map(([start, list]) => ({
    target: Array.isArray(start) ? start[side] : start[language],
    isSelector: Array.isArray(start),
    isView: !list,
    block,
  }));
  while (shots.length < parts.length) {
    const { target, isView } = targets[shots.length];
    const place = async () =>
      page.evaluate(
        ([{ target, isSelector, isView, block }, after]) => {
          const content = document.querySelector(
            '.notion-page-content, .entry-content'
          );
          const find = ({ target, isSelector, isView, block }) => {
            if (isView)
              return [...document.querySelectorAll(block)].find(node =>
                node.querySelector('[role=tab]')
              );
            return [
              ...content.querySelectorAll(isSelector ? target : 'h1, h2, h3'),
            ]
              .filter(node => isSelector || node.textContent.trim() === target)
              .at(-1);
          };
          const found = find({ target, isSelector, isView, block });
          const next = after && find(after);
          const scroller =
            document.querySelector('.notion-scroller.vertical') ||
            document.scrollingElement;
          if (!found) {
            // Notion only has what is near the view.
            const isEnd =
              scroller.scrollTop + scroller.clientHeight >=
              scroller.scrollHeight - 2;
            scroller.scrollTop = isEnd ? 0 : scroller.scrollTop + 700;
            return null;
          }
          const moved = found.getBoundingClientRect().top - 74;
          scroller.scrollTop += moved;
          // Notion first shows a database without its rows.
          const views = [
            ...content.querySelectorAll('.notion-collection_view-block'),
          ];
          const view = views.find(node => node.contains(found));
          // Notion opens a calendar at today, WordPress at the last entries.
          const isOtherMonth =
            /^(Calendar|日历)$/.test(target) &&
            view &&
            !/December 2026|2026年12月/.test(view.innerText);
          if (isOtherMonth) {
            const buttons = [...view.querySelectorAll('[role=button]')];
            const today = buttons.findIndex(node =>
              /^(Today|今天)$/.test(node.textContent.trim())
            );
            buttons[today - 1]?.click();
          }
          const isEmpty = views.some(node => {
            const box = node.getBoundingClientRect();
            return (
              box.height > 0 &&
              box.bottom > 0 &&
              box.top < 500 &&
              /No results|无结果|没有结果/.test(node.innerText)
            );
          });
          return {
            moved,
            isOffline: [...content.querySelectorAll('*')].some(node => {
              const { top } = node.getBoundingClientRect();
              return (
                !node.children.length &&
                top > 0 &&
                top < 500 &&
                /^(Go online to view|连接网络后查看)/.test(node.textContent)
              );
            }),
            isReady:
              !isEmpty &&
              !isOtherMonth &&
              (!view ||
                (view.getBoundingClientRect().height > 150 &&
                  (view.innerText.length > 20 ||
                    view.querySelector('canvas')))),
            top: found.getBoundingClientRect().top,
            next: next?.getBoundingClientRect().top ?? Infinity,
          };
        },
        targets.slice(shots.length, shots.length + 2)
      );
    // What loads on the way moves the place, so it has to stay for a while.
    let found = null;
    let offline = 0;
    let isPicked = !isView;
    for (let [calm, attempt] = [0, 0]; calm < 5; attempt += 1) {
      // Now and then Notion believes it is offline, until the page is opened again.
      offline += found?.isOffline ? 1 : 0;
      if (attempt === 60 || offline === 10) {
        throw new Error(`Not on the page: ${target} ${JSON.stringify(found)}`);
      }
      await page.waitForTimeout(found ? 400 : 250);
      if (found && !isPicked) {
        await pick(page, page.locator(block).first(), target);
        // Out of the way, or it leaves a tooltip in the picture.
        await page.mouse.move(0, 0);
        // Notion opens a timeline at today, WordPress at the first entries.
        if (!side && /^(Timeline|时间线)$/.test(target)) {
          await page.waitForTimeout(2000);
          await page
            .locator(block)
            .first()
            .evaluate(node => {
              const buttons = [...node.querySelectorAll('[role=button]')];
              const today = buttons.findIndex(button =>
                /^(Today|今天)$/.test(button.textContent.trim())
              );
              buttons[today - 1]?.click();
            });
        }
        isPicked = true;
        found = null;
        await page.waitForTimeout(1000);
      }
      const before = found;
      found = await place();
      calm =
        before &&
        found?.isReady &&
        !found.isOffline &&
        Math.abs(found.moved) < 2 &&
        found.top < 90
          ? calm + 1
          : 0;
    }
    if (/^\.notion-(embed|video)/.test(target)) {
      await page
        .locator(target)
        .last()
        .frameLocator('iframe')
        .getByRole('button')
        .first()
        .waitFor({ timeout: 30000 });
      await page.waitForTimeout(1500);
      if ((await place()).isOffline) throw new Error(`Offline: ${target}`);
    }
    const { top, next } = found;
    const ratio = (width + 48) / size.width;
    const height = size.height * ratio;
    const clip = {
      x: Math.max(0, left - 24),
      y: Math.max(0, top - 22),
      width: width + 48,
      height,
    };
    shots.push({
      image: await page.screenshot({ clip }),
      // How much of the picture belongs to this part. The rest is in the next picture as well.
      // A view takes the place of the one before it.
      share: isView ? 1 : Math.min(1, (next - top) / height),
      color,
    });
    // The same once more as with links that have expired.
    if (side && /^(Pictures|图片)/.test(target)) {
      const before = await page.evaluateHandle(() => {
        const images = [...document.querySelectorAll('.entry-content img')];
        const kept = images.map(image => [image, image.cloneNode()]);
        for (const image of images) {
          const { width, height } = image.getBoundingClientRect();
          image.style.cssText = `display: inline-block; width: ${width}px; height: ${height}px`;
          image.removeAttribute('srcset');
          image.alt = 'image.jpg';
          const caption = image.closest('figure')?.querySelector('figcaption');
          if (caption) caption.style.visibility = 'hidden';
          image.src = 'data:image/jpeg;base64,';
        }
        return kept;
      });
      await page.waitForTimeout(300);
      shots.at(-1).broken = await page.screenshot({ clip });
      await before.evaluate(kept =>
        kept.forEach(([image, copy]) => {
          image.replaceWith(copy);
          const caption = copy.closest('figure')?.querySelector('figcaption');
          if (caption) caption.style.visibility = '';
        })
      );
    }
  }
  return shots;
}

/**
 * Pictures of all parts, from the page in Notion or, with an address, from the post.
 *
 * @param {import('playwright').Browser} browser
 * @param {string} language
 * @param {string} [post]
 */
async function capture(browser, language, post = '', shots = [], retries = 8) {
  const page = await browser.newPage({
    viewport: { width: 720, height: 900 },
    deviceScaleFactor: 2,
    colorScheme: 'light',
    locale: language === 'en' ? 'en-US' : 'zh-CN',
  });
  try {
    await page.goto(post || words[language].notion, {
      waitUntil: 'domcontentloaded',
    });
    await page.waitForSelector('.notion-page-content, .entry-content');
    // Not addStyleTag: it fails whenever Notion's own statistics are blocked at that moment.
    await page.evaluate(
      css => {
        const style = document.createElement('style');
        style.textContent = css;
        document.head.append(style);
      },
      // The last part, too, can be at the top of the window.
      `.notion-page-content, .entry-content { padding-bottom: 900px !important } ${
        post
          ? ':root, body { --wp--style--global--content-size: 600px !important } .wp-block-search, body::before { display: none !important } html { scroll-behavior: auto !important }'
          : '.notion-topbar, .notion-floating-table-of-contents { visibility: hidden !important }'
      }`
    );
    await page.waitForTimeout(4000);
    await collect(page, post ? 1 : 0, language, shots);
    return shots;
  } catch (error) {
    // Notion does not always load all views. The next try goes on from here.
    if (!retries) throw error;
  } finally {
    await page.close();
  }
  await new Promise(resolve => setTimeout(resolve, 5000));
  return capture(browser, language, post, shots, retries - 1);
}

/**
 * The film as a page. `show(seconds)` draws any moment of it, so that no frame depends on how
 * fast this computer is. Both windows follow the same clock, and the end leads into the beginning.
 */
function stage(language, [notion, site], icon) {
  const names = parts.map(([start, list]) =>
    list
      ? list[language].split('|')
      : [language === 'en' ? `${start.en} ${view.en}` : `${start.zh}${view.zh}`]
  );
  const all = names.flat().concat(language === 'en' ? 'Form view' : '表单视图');
  const chips = list =>
    list.map(name => `<span class="name"><b>✓</b>${name}</span>`).join('');
  const strip = shots =>
    `<div class="view"><div class="strip">${shots
      .map(
        ({ image, share, color }) =>
          `<div><img src="data:image/png;base64,${image.toString('base64')}"><i style="top: ${share * 100}%; background: ${color}"></i></div>`
      )
      .join('')}</div></div>`;
  const sea = (...wave) =>
    `<g class="wave">${[-1, 0, 1].map(turn => `<g transform="translate(${turn * 1599})">${waves(...wave)}</g>`).join('')}</g>`;

  // When each part has arrived, and when the next one sets off.
  let clock = 0;
  const stops = parts.map(([, list], index) => {
    const from = index ? clock + move : 0;
    clock = from + (list ? 1 : 0.7);
    return [from, clock];
  });
  const length = clock + 4;

  const html = `<!doctype html><style>
    * { box-sizing: border-box; } html { zoom: 1.25; }
    body { margin: 0; width: 1280px; height: 720px; overflow: hidden; position: relative; font: 600 20px Inter, "Noto Sans CJK SC", "Helvetica Neue", sans-serif; background: linear-gradient(#ffd9c9, #fff0e4 80%); }
    .window { position: absolute; top: 80px; width: ${size.width}px; height: ${size.height + 34}px; border-radius: 14px; overflow: hidden; background: #fff; box-shadow: 0 22px 50px rgb(120 40 20 / 22%), 0 2px 10px rgb(120 40 20 / 12%); }
    .bar { position: relative; z-index: 2; height: 34px; display: flex; align-items: center; justify-content: center; font-size: 15px; color: #6b625e; background: #f7f4f2; border-bottom: 1px solid #ece7e4; }
    .bar i { position: absolute; top: 12px; left: 14px; width: 10px; height: 10px; border-radius: 50%; background: #dcd5d1; } .bar i + i { left: 30px } .bar i + i + i { left: 46px }
    .view { height: ${size.height}px; overflow: hidden; }
    .strip { will-change: transform; } .strip div { position: relative; height: ${size.height}px; } .strip img { display: block; width: 100%; height: 100%; } .strip i { position: absolute; inset: auto 0 0; opacity: 0; }
    .names { position: absolute; top: 20px; left: 40px; right: 40px; height: 42px; display: flex; justify-content: center; gap: 10px; }
    .name { padding: 7px 16px; border-radius: 99px; white-space: nowrap; color: #8a2a17; background: #fff; box-shadow: 0 2px 8px rgb(120 40 20 / 12%); }
    .name b { display: inline-block; margin-right: 7px; color: #2e9e5b; }
    #sea { position: absolute; left: 0; bottom: 0; z-index: 6; }
    #end { position: absolute; inset: 0; z-index: 5; padding: 56px 70px; text-align: center; background: linear-gradient(#ffd9c9, #fff0e4 80%); }
    #end h1 { display: flex; align-items: center; justify-content: center; gap: 20px; margin: 0 0 30px; font-size: 52px; letter-spacing: -0.03em; color: #3c130a; } #end svg { width: 76px; height: 76px; }
    #end div { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px 10px; } #end .name { font-size: 19px; }
  </style>${names.map(list => `<div class="names">${chips(list)}</div>`).join('')}
  <div class="window" style="left: 40px"><div class="bar"><i></i><i></i><i></i>Notion</div>${strip(notion)}</div>
  <div class="window" style="right: 40px"><div class="bar"><i></i><i></i><i></i>WordPress</div>${strip(site)}</div>
  <div id="end"><h1>${icon}${words[language].end(all.length)}</h1><div>${chips(all)}</div></div>
  <svg id="sea" width="1280" height="106" viewBox="0 730 1600 132">${sea(796, 6, 4, '#7fbdd3')}<g id="boat">${boat(0, 0, 104)}</g>${sea(816, 7, 3, '#2e80aa')}</svg>`;

  const prepare = ({ stops, length, move, height }) => {
    const $$ = selector => [...document.querySelectorAll(selector)];
    const [strips, covers, rows, seas] = [
      '.strip',
      '.strip i',
      '.names',
      '.wave',
    ].map($$);
    const end = document.querySelector('#end');
    const wall = $$('#end .name');
    const boat = document.querySelector('#boat');
    const between = (from, to, at) =>
      Math.min(1, Math.max(0, (at - from) / (to - from)));
    const ease = at => (at < 0.5 ? 4 * at ** 3 : 1 - (-2 * at + 2) ** 3 / 2);
    const land = at => 1 - (1 - at) ** 3;
    // A little too far, and back.
    const pop = at => 1 + 2.7 * (at - 1) ** 3 + 1.7 * (at - 1) ** 2;
    const last = stops.length - 1;
    const close = stops[last][1];

    window.show = now => {
      const turn = (now / length) * 2 * Math.PI;
      const up = ease(between(close, close + 0.7, now));
      const away = ease(between(length - 0.7, length, now));
      let place = 0;
      for (let index = 1; index <= last; index += 1)
        place += ease(between(stops[index][0] - move, stops[index][0], now));
      const shown = away ? 0 : place;
      for (const strip of strips)
        strip.style.transform = `translateY(${-shown * height}px)`;
      // What the next picture shows as well leaves before that one comes.
      covers.forEach((cover, index) => {
        cover.style.opacity = between(0, 0.04, shown - (index % rows.length));
      });
      rows.forEach((row, index) => {
        const gone = between(0, 0.45, shown - index);
        const isNear = Math.abs(shown - index) < 1;
        row.style.visibility = isNear ? 'visible' : 'hidden';
        if (!isNear) return;
        const come = index && !away ? now - stops[index][0] + 0.3 : 9;
        [...row.children].forEach((chip, order) => {
          const at = between(0, 0.28, come - order * 0.05);
          chip.style.opacity = Math.min(land(at), 1 - gone);
          chip.style.transform = `translateY(${16 * (1 - land(at)) - 16 * gone}px)`;
          chip.firstChild.style.transform = `scale(${pop(between(0.12, 0.45, come - order * 0.05))})`;
        });
      });
      end.style.transform = `translateY(${(1 - up - away) * 100}%)`;
      wall.forEach((chip, index) => {
        const at = between(0, 0.35, now - close - 0.45 - index * 0.022);
        chip.style.opacity = land(at);
        chip.style.transform = `scale(${0.6 + 0.4 * pop(at)})`;
      });
      // Over the sea from left to right, and once around the world at the end.
      const first = 110;
      const way = first + (1380 * place) / last;
      const x =
        now < close
          ? way
          : now < length - 1.6
            ? 1490 + 260 * between(close, close + 1.2, now) ** 2
            : -130 + (first + 130) * land(between(length - 1.6, length, now));
      const swing = turn * 12;
      boat.setAttribute(
        'transform',
        `translate(${x} ${822 + 3 * Math.sin(swing)}) rotate(${3 * Math.cos(swing)})`
      );
      const drift = rounds => (((rounds * now) / length) % 1) * 1600;
      seas[0].setAttribute('transform', `translate(${-drift(2)})`);
      seas[1].setAttribute('transform', `translate(${drift(3)})`);
    };
  };
  return {
    html,
    length,
    prepare,
    options: { stops, length, move, height: size.height },
  };
}

/**
 * Draws a film with several pages at once.
 *
 * @param {import('playwright').Browser} browser
 * @param {{width: number, height: number}} viewport
 * @param {{html: string, prepare: Function, options: Object, length: number}} scene
 * @param {(input: string[], count: number) => Promise<void>} encode Gets the options of ffmpeg for the frames.
 * @param {number} [moment] The second of the picture to return.
 * @return {Promise<Buffer>} That picture.
 */
async function render(browser, viewport, scene, encode, moment = 0) {
  const { html, length, prepare, options } = scene;
  const folder = fs.mkdtempSync(path.join(os.tmpdir(), 'foldship-film-'));
  const count = Math.round(length * rate);
  let next = 0;
  let still;
  const draw = async () => {
    const page = await browser.newPage({ viewport });
    await page.setContent(html);
    await page.evaluate(() =>
      Promise.all([...document.images].map(image => image.decode()))
    );
    await page.evaluate(prepare, options);
    const session = await page.context().newCDPSession(page);
    while (next < count) {
      const index = next;
      next += 1;
      await page.evaluate(now => window.show(now), index / rate);
      const { data } = await session.send('Page.captureScreenshot', {
        format: 'jpeg',
        quality: 97,
      });
      fs.writeFileSync(
        path.join(folder, `${String(index).padStart(5, '0')}.jpg`),
        Buffer.from(data, 'base64')
      );
    }
    still ||= await page
      .evaluate(now => window.show(now), moment)
      .then(() => page.screenshot());
    await page.close();
  };
  try {
    await Promise.all(Array.from({ length: 3 }, draw));
    await encode(
      `-y -v error -framerate ${rate} -i`
        .split(' ')
        .concat(path.join(folder, '%05d.jpg')),
      count
    );
  } finally {
    fs.rmSync(folder, { recursive: true });
  }
  return still;
}

/**
 * Saves the film as AVIF, and as WebP for old browsers.
 *
 * @param {import('playwright').Browser} browser
 * @param {string} language
 * @param {Buffer[][]} shots
 * @param {string} icon
 * @param {string} file Without its ending.
 * @return {Promise<Buffer>} Code and math on both sides, for those who want no motion.
 */
async function film(browser, language, shots, icon, file) {
  const scene = stage(language, shots, icon);
  const code = parts.findIndex(([start]) => start.en?.startsWith('Code'));
  return render(
    browser,
    { width: 1600, height: 900 },
    scene,
    async (input, count) => {
      const encode = (type, options) =>
        run('ffmpeg', [
          ...input,
          ...options.split(' '),
          ...['-loop', '0', `${file}.${type}`],
        ]);
      await Promise.all([
        encode(
          'avif',
          '-pix_fmt yuv420p -c:v libsvtav1 -crf 32 -preset 6 -g 600'
        ),
        encode(
          'webp',
          '-vf fps=15,scale=960:-2:flags=lanczos -c:v libwebp_anim -quality 60 -compression_level 4'
        ),
      ]);
      for (const type of ['avif', 'webp'])
        console.log(
          `${path.basename(file)}.${type}  ${count} frames, ${Math.round(fs.statSync(`${file}.${type}`).size / 1024)} KB`
        );
    },
    scene.options.stops[code][1]
  );
}

module.exports = { capture, film, parts, render, size };
