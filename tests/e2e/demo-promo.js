/**
 * The films for other websites: 28 seconds without sound, in 16:9 and 9:16. What is in the windows
 * is the same as in the film of the README, or was recorded for these in the real plugin.
 *
 * Used by demo.js.
 */
'use strict';

const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { boat, waves } = require('./demo-files.js');
const { parts, render, size } = require('./demo-blocks.js');

const words = {
  en: {
    lines: [
      'Notion’s file links expire in about an hour.',
      'Foldship keeps the files on your site.',
      'Write in Notion. Publish on WordPress.',
      'All 10 database views, filters and sorts included.',
      'Direct to Notion. No middleware.',
      'AI assistants can publish and check, too.',
    ],
    ask: title => `Publish “${title}” and check it.`,
    free: 'Free and open source (GPL-3.0). No Pro tier.',
  },
  zh: {
    lines: [
      'Notion 的文件链接，约一小时后失效',
      'Foldship 把文件存进你的网站',
      '在 Notion 里写，在 WordPress 上发布',
      '全部 10 种数据库视图，筛选和排序都在',
      '直连 Notion，不经过中间服务',
      'AI 助手也能发布和检查',
    ],
    ask: title => `发布《${title}》，再检查一下页面。`,
    free: 'GPL-3.0 免费开源，没有 Pro 版',
  },
};
const links = [
  'foldship.frankloong.com/demo',
  'github.com/Frank-Loong/Foldship',
];

/** When each scene begins, and the end. The first two share their windows. */
const starts = [0, 2.3, 4, 11.4, 17.8, 21.2, 24.6, 28];
/** The parts to pass by, as their first name in English. */
const tour = ['Images', 'Rich text', 'Code', 'Mermaid', 'Columns', 'Bulleted'];

const shapes = {
  '16x9': { width: 1920, height: 1080 },
  '9x16': { width: 1080, height: 1920 },
};

/** Where the windows are: left, top, width and height without the bar. */
const places = {
  '16x9': {
    pair: [
      [40, 132, 905, 766],
      [975, 132, 905, 766],
    ],
    views: [140, 132, 1640, 780],
    setup: [298, 132, 1324, 780],
    report: [300, 250, 1320, 500],
  },
  '9x16': {
    pair: [
      [40, 250, 1000, 704],
      [40, 1036, 1000, 704],
    ],
    views: [40, 250, 1000, 1400],
    setup: [40, 470, 1000, 891],
    report: [40, 470, 1000, 580],
  },
};

const source = image => `data:image/png;base64,${image.toString('base64')}`;
const escape = text =>
  text.replace(/[&<>]/g, sign => `&#${sign.charCodeAt(0)};`);

function stage(language, shape, { notion, site, setup, views, report, icon }) {
  const { width, height } = shapes[shape];
  const isTall = height > width;
  const say = words[language];
  const place = places[shape];
  const shown = tour.map(name =>
    parts.findIndex(([, list]) => list?.en.startsWith(name))
  );
  const step = (place.pair[0][2] * size.height) / size.width;
  const box = ([left, top, wide, high], title, content) =>
    `<div class="window" style="left:${left}px;top:${top}px;width:${wide}px;height:${high + 50}px"><div class="bar"><i></i><i></i><i></i>${title}</div><div class="view">${content}</div></div>`;
  const strip = (shots, more = '') =>
    `<div class="strip">${shown.map(index => `<div style="height:${step}px"><img src="${source(shots[index].image)}"><i style="top:${shots[index].share * 100}%;background:${shots[index].color}"></i></div>`).join('')}${more}</div>`;
  const pile = images =>
    images.map(image => `<img class="card" src="${source(image)}">`).join('');
  const call = (name, result) =>
    `<div class="call"><b>foldship/${name}</b><pre>${escape(result)}</pre></div>`;
  const sea = (...wave) =>
    `<g class="wave">${[-1, 0, 1].map(turn => `<g transform="translate(${turn * 1599})">${waves(...wave)}</g>`).join('')}</g>`;

  const html = `<!doctype html><style>
    * { box-sizing: border-box; }
    body { margin: 0; width: ${width}px; height: ${height}px; overflow: hidden; position: relative; font: 600 24px Inter, "Noto Sans CJK SC", "Helvetica Neue", sans-serif; color: #3c130a; background: linear-gradient(#ffd9c9, #fff0e4 80%); }
    .scene { position: absolute; inset: 0; }
    h1 { position: absolute; left: ${isTall ? 70 : 40}px; right: ${isTall ? 70 : 40}px; top: 0; height: ${isTall ? 250 : 132}px; margin: 0; padding-top: ${isTall ? 50 : 0}px; display: grid; place-items: center; text-align: center; text-wrap: balance; word-break: keep-all; font-size: ${isTall ? 58 : 54}px; line-height: 1.2; letter-spacing: -0.03em; }
    ${isTall ? 'h1:nth-of-type(5), h1:nth-of-type(6) { top: 200px; }' : ''}
    .window { position: absolute; border-radius: 20px; overflow: hidden; background: #fff; box-shadow: 0 30px 70px rgb(120 40 20 / 22%), 0 3px 14px rgb(120 40 20 / 12%); }
    .bar { position: relative; z-index: 2; height: 50px; display: grid; place-items: center; font-size: 22px; color: #6b625e; background: #f7f4f2; border-bottom: 1px solid #ece7e4; }
    .bar i { position: absolute; top: 18px; left: 20px; width: 14px; height: 14px; border-radius: 50%; background: #dcd5d1; } .bar i + i { left: 42px } .bar i + i + i { left: 64px }
    .view { position: relative; height: calc(100% - 50px); overflow: hidden; }
    .strip { position: relative; will-change: transform; } .strip div { position: relative; } .strip img { display: block; width: 100%; height: 100%; } .strip i { position: absolute; inset: auto 0 0; opacity: 0; } .strip #broken { position: absolute; inset: 0 0 auto; height: ${step}px; }
    .card { position: absolute; left: 0; top: 0; width: 100%; } #setup .card { ${isTall ? 'width: 151%; left: -40%;' : ''} }
    #report .view { padding: ${isTall ? '46px 48px' : '40px 56px'}; font-size: ${isTall ? 34 : 32}px; } .ask { width: fit-content; margin: 0 0 34px auto; padding: 16px 26px; border-radius: 26px; color: #8a2a17; background: #ffe7dd; }
    .call { margin-bottom: 30px; } .call b { display: block; margin-bottom: 8px; font-size: 27px; } .call b::before { content: "✓"; margin-right: 14px; color: #2e9e5b; }
    pre { margin: 0 0 0 38px; white-space: pre-wrap; overflow-wrap: anywhere; font: 500 ${isTall ? 27 : 26}px/1.5 "DejaVu Sans Mono", "Noto Sans CJK SC", monospace; color: #6b625e; }
    #end { display: flex; flex-direction: column; align-items: center; justify-content: center; padding-bottom: ${isTall ? 260 : 170}px; text-align: center; } #end svg { width: 148px; height: 148px; filter: drop-shadow(0 14px 26px rgb(120 30 10 / 25%)); }
    #end strong { margin: 26px 0 14px; font-size: 116px; line-height: 1; letter-spacing: -0.04em; } #end p { margin: 0 0 46px; font-size: 38px; font-weight: 500; } #end span { font-size: 34px; line-height: 1.6; color: #c33420; }
    #sea { position: absolute; left: 0; bottom: 0; z-index: 9; }
  </style>
  <div class="scene" id="pair">${box(place.pair[0], 'Notion', strip(notion))}${box(place.pair[1], 'WordPress', strip(site, `<img id="broken" src="${source(site[shown[0]].broken)}">`))}</div>
  <div class="scene" id="views">${box(place.views, 'WordPress', pile(views))}</div>
  <div class="scene" id="setup">${box(place.setup, 'WordPress', pile(setup))}</div>
  <div class="scene" id="report">${box(place.report, 'MCP', `<p class="ask">${escape(say.ask(report.title))}</p>${call('publish-page', report.publish)}${call('check-page', report.check)}`)}</div>
  ${say.lines.map(line => `<h1>${line}</h1>`).join('')}
  <div class="scene" id="end">${icon}<strong>Foldship</strong><p>${say.free}</p>${links.map(link => `<span>${link}</span>`).join('')}</div>
  <svg id="sea" width="${width}" height="${isTall ? 150 : 118}" viewBox="0 ${isTall ? 736 : 754} ${isTall ? 900 : 1600} ${isTall ? 125 : 98}">${sea(796, 6, 4, '#7fbdd3')}<g id="boat">${boat(0, 0, 84)}</g>${sea(816, 7, 3, '#2e80aa')}</svg>`;

  const prepare = ({ starts, step, last, wide }) => {
    const $ = selector => document.querySelector(selector);
    const $$ = selector => [...document.querySelectorAll(selector)];
    const between = (from, to, at) =>
      Math.min(1, Math.max(0, (at - from) / (to - from)));
    const ease = at => (at < 0.5 ? 4 * at ** 3 : 1 - (-2 * at + 2) ** 3 / 2);
    const land = at => 1 - (1 - at) ** 3;
    const length = starts.at(-1);
    const strips = $$('.strip');
    const covers = strips.map(strip => [...strip.querySelectorAll('i')]);
    const lines = $$('h1');
    const seas = $$('.wave');
    const cards = name => $$(`#${name} .card`);
    const piles = { views: cards('views'), setup: cards('setup') };
    // Each scene, when it comes and when it goes. Nothing is before the first picture.
    const scenes = [
      ['pair', -1, starts[3]],
      ['views', starts[3], starts[4]],
      ['setup', starts[4], starts[5]],
      ['report', starts[5], starts[6]],
      ['end', starts[6], length + 1],
    ].map(([id, from, to]) => [$(`#${id}`), from, to]);
    const appear = (node, from, to, now, way) => {
      const come = land(between(from, from + 0.45, now));
      const gone = between(to - 0.25, to, now);
      node.style.visibility = come && gone < 1 ? 'visible' : 'hidden';
      node.style.opacity = Math.min(come, 1 - gone);
      node.style.transform = `translateY(${way * (1 - come)}px)`;
    };
    const turn = (pile, from, to, now) => {
      const index = between(from, to, now) * pile.length;
      pile.forEach((card, place) => {
        card.style.opacity = place ? between(place, place + 0.15, index) : 1;
      });
    };

    window.show = now => {
      for (const [node, from, to] of scenes) appear(node, from, to, now, 50);
      lines.forEach((line, index) =>
        appear(line, index ? starts[index] : -1, starts[index + 1], now, 18)
      );
      $('#broken').style.opacity =
        1 - between(starts[1], starts[1] + 0.35, now);
      // From one part to the next, with a rest at each.
      const pace = (starts[3] - 0.3 - starts[2]) / last;
      let place = 0;
      for (let index = 0; index < last; index += 1) {
        const from = starts[2] + index * pace;
        place += ease(between(from, from + 0.6, now));
      }
      strips.forEach((strip, side) => {
        strip.style.transform = `translateY(${-place * step}px)`;
        covers[side].forEach((cover, index) => {
          cover.style.opacity = between(0, 0.04, place - index);
        });
      });
      turn(piles.views, starts[3] + 0.2, starts[4] - 0.2, now);
      turn(piles.setup, starts[4] + 0.2, starts[5] - 0.6, now);
      const calls = [$('.ask'), ...$$('.call')];
      calls.forEach((call, index) => {
        const at = land(between(0, 0.35, now - starts[5] - 0.25 - index * 0.7));
        call.style.opacity = at;
        call.style.transform = `translateY(${16 * (1 - at)}px)`;
      });
      const swing = (now / length) * 22 * Math.PI;
      $('#boat').setAttribute(
        'transform',
        `translate(${wide * (0.08 + (0.84 * now) / length)} ${820 + 3 * Math.sin(swing)}) rotate(${3 * Math.cos(swing)})`
      );
      seas[0].setAttribute('transform', `translate(${-((now * 40) % 1600)})`);
      seas[1].setAttribute('transform', `translate(${(now * 60) % 1600})`);
    };
  };
  return {
    html,
    length: starts.at(-1),
    prepare,
    options: {
      starts,
      step,
      last: shown.length - 1,
      wide: isTall ? 900 : 1600,
    },
  };
}

/**
 * Saves both shapes as MP4.
 *
 * @param {import('playwright').Browser} browser
 * @param {string} language
 * @param {Object} scenes  What was recorded: notion, site, setup, views (by shape), report and icon.
 * @param {string} folder
 */
async function promo(browser, language, scenes, folder) {
  fs.mkdirSync(folder, { recursive: true });
  for (const shape of Object.keys(shapes)) {
    const file = path.join(folder, `foldship-${language}-${shape}.mp4`);
    await render(
      browser,
      shapes[shape],
      stage(language, shape, { ...scenes, views: scenes.views[shape] }),
      async (input, count) => {
        execFileSync('ffmpeg', [
          ...input,
          ...'-c:v libx264 -preset slow -crf 18 -pix_fmt yuv420p -color_range tv -vf scale=out_range=tv:out_color_matrix=bt709:flags=lanczos+accurate_rnd+full_chroma_int+full_chroma_inp -colorspace bt709 -color_primaries bt709 -color_trc bt709 -movflags +faststart'.split(
            ' '
          ),
          file,
        ]);
        console.log(
          `${path.basename(file)}  ${count} frames, ${Math.round(fs.statSync(file).size / 1024)} KB`
        );
      }
    );
  }
}

module.exports = { promo, stage };
