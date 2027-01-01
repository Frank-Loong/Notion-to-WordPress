/**
 * The film at the top of the README: the article with every kind of block, in the real Notion on
 * the left and in the real WordPress on the right, while a boat brings one part after the other.
 *
 * Used by demo.js. Needs the Internet, because Notion, the map and the videos come from there.
 */
'use strict';

const { boat, waves } = require('./demo-files.js');
const { Recording } = require('./demo-recording.js');

const size = { width: 580, height: 500 };
const words = {
  en: {
    notion: 'https://frankloong.notion.site/4487544376be817d8c11e95cff526456',
    end: count => `${count} kinds of content. One click.`,
  },
  zh: {
    notion: 'https://frankloong.notion.site/4487544376be818c869ff088c7cba625',
    end: count => `${count} 种内容，一键同步`,
  },
};

/** Each part: where it begins, in both languages or as selectors for Notion and WordPress, and what is in it. */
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
  [
    ['.notion-video-block', '.notion-video'],
    { en: 'YouTube|Page links|Subpages', zh: 'YouTube|页面链接|子页面' },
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

/** Both windows show the same part. Adds the pictures of one side that are missing. */
async function collect(page, side, language, shots) {
  const { left, width } = await page
    .locator('.notion-page-content [data-block-id], .entry-content > *')
    .first()
    .evaluate(node => {
      const box = node.getBoundingClientRect();
      return { left: box.left, width: box.width };
    });
  for (const [start, list] of parts.slice(shots.length)) {
    const target = Array.isArray(start) ? start[side] : start[language];
    const place = async () =>
      page.evaluate(
        ({ target, isSelector, isView }) => {
          const content = document.querySelector(
            '.notion-page-content, .entry-content'
          );
          const found = isSelector
            ? [...content.querySelectorAll(target)].at(-1)
            : [
                ...content.querySelectorAll(
                  isView
                    ? '.notion-collection-view-tab, .notion-database-title'
                    : 'h1, h2, h3'
                ),
              ]
                .filter(node => node.textContent.trim() === target)
                .at(-1);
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
            isOffline: /Go online to view|连接网络后查看/.test(
              content.innerText
            ),
            isReady:
              !isEmpty &&
              (!view ||
                (view.getBoundingClientRect().height > 150 &&
                  (view.innerText.length > 20 ||
                    view.querySelector('canvas')))),
            top: found.getBoundingClientRect().top,
          };
        },
        { target, isSelector: Array.isArray(start), isView: !list }
      );
    // What loads on the way moves the place, so it has to stay for a while.
    let found = null;
    let offline = 0;
    for (let [calm, attempt] = [0, 0]; calm < 5; attempt += 1) {
      // Now and then Notion believes it is offline, until the page is opened again.
      offline += found?.isOffline ? 1 : 0;
      if (attempt === 60 || offline === 10) {
        throw new Error(`Not on the page: ${target} ${JSON.stringify(found)}`);
      }
      await page.waitForTimeout(found ? 400 : 250);
      const before = found;
      found = await place();
      calm =
        before && found?.isReady && Math.abs(found.moved) < 2 && found.top < 90
          ? calm + 1
          : 0;
    }
    const { top } = found;
    const ratio = (width + 48) / size.width;
    shots.push(
      await page.screenshot({
        clip: {
          x: Math.max(0, left - 24),
          y: Math.max(0, top - 22),
          width: width + 48,
          height: size.height * ratio,
        },
      })
    );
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
    await page.addStyleTag({
      content: post
        ? ':root, body { --wp--style--global--content-size: 600px !important } .wp-block-search, body::before { display: none !important } html { scroll-behavior: auto !important }'
        : '.notion-topbar, .notion-floating-table-of-contents { visibility: hidden !important }',
    });
    // The last part, too, can be at the top of the window.
    await page.addStyleTag({
      content:
        '.notion-page-content, .entry-content { padding-bottom: 900px !important }',
    });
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

/** @return {Promise<Recording>} */
async function blocks(browser, language, [notion, site], icon) {
  const say = words[language];

  const names = parts.map(([start, list]) =>
    list
      ? list[language].split('|')
      : [language === 'en' ? `${start.en} ${view.en}` : `${start.zh}${view.zh}`]
  );
  const all = names.flat().concat(language === 'en' ? 'Form view' : '表单视图');
  const stage = await browser.newPage({
    viewport: { width: 1280, height: 720 },
    deviceScaleFactor: 1,
  });
  const show = image =>
    `<img src="data:image/png;base64,${image.toString('base64')}">`;
  await stage.setContent(`<!doctype html><style>
    * { box-sizing: border-box; }
    body { margin: 0; width: 1280px; height: 720px; overflow: hidden; position: relative; font: 600 20px Inter, "Noto Sans CJK SC", "Helvetica Neue", sans-serif; background: linear-gradient(#ffd9c9, #fff0e4 80%); }
    .window { position: absolute; top: 80px; width: ${size.width}px; height: ${size.height + 34}px; border-radius: 14px; overflow: hidden; background: #fff; box-shadow: 0 22px 50px rgb(120 40 20 / 22%), 0 2px 10px rgb(120 40 20 / 12%); }
    .bar { position: relative; z-index: 2; height: 34px; display: flex; align-items: center; justify-content: center; font-size: 15px; color: #6b625e; background: #f7f4f2; border-bottom: 1px solid #ece7e4; }
    .bar i { position: absolute; top: 12px; left: 14px; width: 10px; height: 10px; border-radius: 50%; background: #dcd5d1; } .bar i + i { left: 30px } .bar i + i + i { left: 46px }
    .window img { position: absolute; top: 34px; left: 0; width: 100%; visibility: hidden; }
    #names { position: absolute; top: 20px; left: 40px; right: 40px; height: 42px; display: flex; justify-content: center; gap: 10px; }
    .name { padding: 7px 16px; border-radius: 99px; white-space: nowrap; color: #8a2a17; background: #fff; box-shadow: 0 2px 8px rgb(120 40 20 / 12%); opacity: .45; }
    .name.is-here { opacity: 1; } .name.is-here::before { content: "✓ "; color: #2e9e5b; }
    #sea { position: absolute; left: 0; bottom: 0; }
    #end { position: absolute; inset: 0; z-index: 5; display: none; padding: 56px 70px; text-align: center; background: linear-gradient(#ffd9c9, #fff0e4 80%); }
    #end h1 { display: flex; align-items: center; justify-content: center; gap: 20px; margin: 0 0 30px; font-size: 52px; letter-spacing: -0.03em; color: #3c130a; } #end svg { width: 76px; height: 76px; }
    #end div { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px 10px; } #end .name { font-size: 19px; }
  </style><div id="names"></div>
  <div class="window" id="left" style="left: 40px"><div class="bar"><i></i><i></i><i></i>Notion</div>${notion.map(show).join('')}</div>
  <div class="window" id="right" style="right: 40px"><div class="bar"><i></i><i></i><i></i>WordPress</div>${site.map(show).join('')}</div>
  <div id="end"><h1>${icon}${say.end(all.length)}</h1><div>${all
    .map(name => `<span class="name is-here">${name}</span>`)
    .join('')}</div></div>
  <svg id="sea" style="z-index: 6" width="1280" height="106" viewBox="0 730 1600 132"></svg>`);
  const film = new Recording(stage, { x: 0, y: 0, width: 1280, height: 720 });
  let turn = 0;
  const draw = async ({ part, left = 1, right = 1, at, done, ms }) => {
    turn += 0.25;
    await stage.evaluate(
      ({ part, left, right, names, done, sea }) => {
        const slide = (window, moved) =>
          document
            .querySelectorAll(`#${window} img`)
            .forEach((image, index) => {
              image.style.visibility =
                index === part || (index === part - 1 && moved < 1)
                  ? 'visible'
                  : 'hidden';
              image.style.transform = `translateY(${(index === part ? 1 - moved : -moved) * 100}%)`;
            });
        slide('left', left);
        slide('right', right);
        document.querySelector('#names').innerHTML = names
          .map(
            name => `<span class="name${done ? ' is-here' : ''}">${name}</span>`
          )
          .join('');
        document.querySelector('#sea').innerHTML = sea;
      },
      {
        part,
        left,
        right,
        names: names[part],
        done,
        sea:
          waves(796, 6, 4, '#7fbdd3', turn) +
          boat(
            at,
            822 + 3 * Math.sin(turn),
            104,
            undefined,
            3 * Math.cos(turn)
          ) +
          waves(816, 7, 3, '#2e80aa', -turn),
      }
    );
    await film.hold(ms);
  };
  const ease = step => 0.5 - Math.cos(step * Math.PI) / 2;
  const way = part => 110 + (1380 * part) / (parts.length - 1);
  await draw({ part: 0, at: way(0), done: true, ms: 1200 });
  for (let part = 1; part < parts.length; part += 1) {
    for (let step = 1; step <= 8; step += 1)
      await draw({
        part,
        left: ease(Math.min(1, step / 4)),
        right: ease(Math.max(0, (step - 4) / 4)),
        at: way(part - 1 + ease(step / 8)),
        done: step === 8,
        ms: 45,
      });
    await draw({
      part,
      at: way(part),
      done: true,
      ms: parts[part][1] ? 1150 : 800,
    });
  }
  await stage.evaluate(() => {
    document.querySelector('#end').style.display = 'block';
  });
  await draw({
    part: parts.length - 1,
    at: way(parts.length - 1),
    done: true,
    ms: 2800,
  });
  await stage.close();
  return film;
}

module.exports = { blocks, capture };
