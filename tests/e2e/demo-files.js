#!/usr/bin/env node
/**
 * Makes the pictures, the sound and the other files of the sample content (demo-content.php), so that
 * nothing in it belongs to somebody else:
 *
 *   node tests/e2e/demo-files.js <folder>
 *
 * Needs Playwright with Chromium, and ffmpeg.
 */
'use strict';

const { execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright');

const [width, height] = [1600, 900];

/** The boat of the icon, in any paper. */
function boat(
  x,
  y,
  size,
  [light, mid, dark] = ['#fff', '#ffeae4', '#ffd9cf'],
  tilt = 0
) {
  return `<g transform="translate(${x} ${y}) rotate(${tilt}) scale(${size / 104}) translate(-64 -98)">
    <path fill="${light}" d="M64 26 39 71l25 9.5Z"/><path fill="${dark}" d="M64 26v54.5L89 71Z"/>
    <path fill="${mid}" d="m12 58 52 20v20H38.2a6 6 0 0 1-5.1-2.8Z"/><path fill="${light}" d="M116 58 64 78v20h25.8a6 6 0 0 0 5.1-2.8Z"/></g>`;
}

/** A line of hills or waves. `shift` moves it, and a whole turn brings it back. */
function waves(level, swing, count, color, shift = 0) {
  let line = `M0 ${height}`;
  for (let x = 0; x <= width; x += 10) {
    const at = (x / width) * count * 2 * Math.PI + shift;
    line += `L${x} ${(level + swing * Math.sin(at) + (swing / 3) * Math.sin(2 * at + 1)).toFixed(1)}`;
  }
  return `<path fill="${color}" d="${line}L${width} ${height}Z"/>`;
}

const sky = (top, bottom) =>
  `<defs><linearGradient id="sky" x2="0" y2="1"><stop stop-color="${top}"/><stop offset="1" stop-color="${bottom}"/></linearGradient></defs><rect width="${width}" height="${height}" fill="url(#sky)"/>`;
const disc = (x, y, radius, color, opacity = 1) =>
  `<circle cx="${x}" cy="${y}" r="${radius}" fill="${color}" fill-opacity="${opacity}"/>`;
const svg = content =>
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}" width="${width}" height="${height}">${content}</svg>`;

const papers = {
  blue: ['#dbeefb', '#bcdcf1', '#98c5e2'],
  yellow: ['#fff3c4', '#fbe293', '#efc95f'],
  green: ['#dff2e1', '#bfe2c5', '#97c9a3'],
  night: ['#e8ebff', '#c3c9ee', '#9aa3d6'],
};
// Always the same stars and the same rain.
const scattered = (count, draw) =>
  Array.from({ length: count }, (_, index) =>
    draw(
      Math.round(((index * 0.7549) % 1) * width),
      Math.round(((index * 0.5698) % 1) * height),
      index
    )
  ).join('');

function sea(turn = 0) {
  const roll = Math.sin(turn);
  return svg(
    sky('#96d0e2', '#e8f4f0') +
      disc(380, 220, 76, '#fffae0') +
      waves(590, 10, 4, '#60acc8', turn) +
      boat(800, 720 + 9 * roll, 430, undefined, 3 * Math.cos(turn)) +
      waves(675, 14, 3, '#2e80aa', -turn)
  );
}

const pictures = {
  sea: sea(),
  dawn: svg(
    sky('#ffb088', '#ffe8c8') +
      disc(1130, 370, 100, '#fff6e2') +
      waves(510, 70, 1.4, '#e28e8a') +
      waves(620, 50, 2, '#a8627e', 1.7) +
      waves(745, 34, 1.5, '#603e68', 3.4)
  ),
  forest: svg(
    sky('#cee2c4', '#f6f4dc') +
      disc(820, 260, 82, '#fffae6') +
      waves(470, 76, 1, '#96be96') +
      waves(590, 60, 1.5, '#589276', 1.7) +
      waves(700, 12, 4, '#7fb6a8') +
      boat(1060, 770, 200) +
      waves(765, 9, 5, '#4f9688', 2) +
      // A duck, unimpressed.
      '<g transform="translate(560 690)"><path fill="#fff" d="M0 62c40 34 128 34 158-6 8-12 10-30 6-44-18 20-52 22-76 16C84-10 64-34 34-34 8-34-8-14-6 8c-4 22 0 42 6 54Z"/><path fill="#f6a04d" d="m-6-6-38 8c-6 2-6 10 0 12l40 2Z"/><circle cx="18" cy="-8" r="6" fill="#26333b"/><path fill="none" stroke="#dfe8e4" stroke-width="7" stroke-linecap="round" d="M62 40c22 14 52 12 70-4"/></g>' +
      waves(790, 8, 6, '#3d8273', 1)
  ),
  harbour: svg(
    sky('#fbc7a4', '#fdeed9') +
      disc(420, 300, 90, '#fff8e8') +
      waves(560, 40, 1.2, '#d99b8f', 1) +
      waves(640, 9, 5, '#6fa9bd') +
      boat(420, 730, 250, papers.yellow, -3) +
      boat(1200, 720, 230, papers.green, 3) +
      waves(690, 10, 4, '#4a8fae', 1) +
      boat(800, 820, 330) +
      waves(785, 12, 3, '#2f7396', 2)
  ),
  night: svg(
    sky('#1b2350', '#4c5a94') +
      scattered(70, (x, y, index) =>
        disc(x, y * 0.6, 1.5 + (index % 3), '#fff', 0.35 + (index % 4) * 0.15)
      ) +
      '<path fill="#fdf6d8" d="M1190 140a92 92 0 1 0 84 130 74 74 0 0 1-84-130Z"/>' +
      waves(600, 10, 4, '#34457f') +
      boat(760, 730, 380, papers.night, -4) +
      waves(690, 14, 3, '#1f2c5e', 2)
  ),
  rain: svg(
    sky('#8fa3b3', '#d3dde2') +
      `<g fill="#f2f6f8"><circle cx="520" cy="210" r="90"/><circle cx="630" cy="170" r="120"/><circle cx="760" cy="215" r="95"/><rect x="450" y="205" width="390" height="96" rx="48"/></g>` +
      waves(600, 12, 4, '#6b8ba0') +
      boat(880, 720, 340, papers.blue, 8) +
      waves(680, 18, 3, '#48687e', 1) +
      `<g stroke="#eef4f7" stroke-opacity=".55" stroke-width="4" stroke-linecap="round">${scattered(110, (x, y) => `<path d="m${x} ${y} -10 34"/>`)}</g>`
  ),
};

// The folds, on a cutting mat.
const mat = content =>
  svg(
    `<rect width="${width}" height="${height}" fill="#fdf1e9"/><g stroke-linejoin="round" stroke="#ea8a74" stroke-width="5">${content}</g>`
  );
const dashed = d =>
  `<path d="${d}" fill="none" stroke="#ea3f2b" stroke-width="6" stroke-dasharray="20 16"/>`;
const arrow = d =>
  `<path d="${d}" fill="none" stroke="#ea3f2b" stroke-width="10" stroke-linecap="round" marker-end="url(#tip)"/>`;
const tip =
  '<defs><marker id="tip" viewBox="0 0 10 10" refX="5" refY="5" markerWidth="4.5" markerHeight="4.5" orient="auto-start-reverse"><path d="M0 0 10 5 0 10Z" fill="#ea3f2b" stroke="none"/></marker></defs>';
Object.assign(pictures, {
  'fold-1': mat(
    `${tip}<path fill="#fff" d="M540 90h520v720H540Z"/>${dashed('M540 450h520')}${arrow('M1130 190c100 130 100 380 10 500')}`
  ),
  'fold-2': mat(
    `${tip}<path fill="#ffeae4" d="M440 680h720v80H440Z"/><path fill="#fff" d="M800 190 440 550v130h360Z"/><path fill="#ffd9cf" d="M800 190v490h360V550Z"/>${dashed('M800 190v490')}${arrow('M400 300c60-90 150-130 250-120')}${arrow('M1200 300c-60-90-150-130-250-120')}`
  ),
  'fold-3': mat(
    `${tip}<path fill="#fff" d="M800 170 440 600h360Z"/><path fill="#ffd9cf" d="M800 170v430h360Z"/><path fill="#ffeae4" d="M400 600h800l-60 120H460Z"/>${arrow('M360 790c-50-60-60-120-30-190')}${arrow('M1240 790c50-60 60-120 30-190')}`
  ),
  'fold-4': mat(
    `${tip}<g stroke-width=".9">${boat(800, 760, 640)}</g>${arrow('M420 340 290 250')}${arrow('M1180 340l130-90')}`
  ),
});

const sheet = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 210 297" width="210mm" height="297mm" style="display:block">
  <g fill="none" stroke="#ea3f2b" stroke-width=".5" stroke-dasharray="3 2.4"><path d="M0 148.5h210M105 0v297M0 43.5 105 148.5 210 43.5M0 253.5 105 148.5 210 253.5"/></g>
  <g transform="translate(70 96) scale(.55)">${boat(64, 98, 104, ['#fff', '#ffeae4', '#ffd9cf']).replace('<g ', '<g stroke="#ea8a74" stroke-width="1.4" stroke-linejoin="round" ')}</g></svg>`;

// A pond to play with: a click launches a boat.
const pond = `<!doctype html>
<meta charset="utf-8">
<style>
  html { height: 100%; }
  body { margin: 0; height: 100%; overflow: hidden; position: relative; cursor: pointer; background: linear-gradient(#96d0e2, #e8f4f0 30%, #2e80aa 30%, #246a90); }
  svg { position: absolute; width: 92px; margin: -74px 0 0 -46px; animation: sail 14s linear infinite, roll 2.4s ease-in-out infinite alternate; }
  @keyframes sail { 60% { left: 110%; opacity: 1; } 60.1% { left: -10%; opacity: 0; } 61% { left: -10%; opacity: 1; } }
  @keyframes roll { from { transform: rotate(-5deg); } to { transform: rotate(5deg) translateY(4px); } }
</style>
<body>
<script>
  const papers = ${JSON.stringify([['#fff', '#ffeae4', '#ffd9cf'], papers.yellow, papers.green, papers.blue].map(paper => boat(64, 98, 104, paper)))};
  let count = 0;
  // In percent, because the script can run before the page has its size.
  const launch = (x, y, age = 0) => {
    document.body.insertAdjacentHTML('beforeend', '<svg viewBox="8 20 112 82" style="left:' + x + '%;top:' + Math.max(y, 42) + '%;animation-delay:-' + age + 's">' + papers[count++ % papers.length] + '</svg>');
    if (document.querySelectorAll('svg').length > 12) document.querySelector('svg').remove();
  };
  document.addEventListener('click', event => launch((event.clientX / innerWidth) * 100, (event.clientY / innerHeight) * 100));
  launch(20, 42);
  launch(50, 58, 5);
  launch(80, 50, 10);
</script>
`;
const ducks =
  'Day,Ducks,Mood\nMonday,2,curious\nTuesday,5,hungry\nWednesday,0,suspicious\n';

async function make(folder) {
  fs.mkdirSync(folder, { recursive: true });
  fs.writeFileSync(path.join(folder, 'pond.html'), pond);
  fs.writeFileSync(path.join(folder, 'ducks.csv'), ducks);
  // The horn of a very small ship.
  execFileSync('ffmpeg', [
    '-y',
    '-v',
    'error',
    '-f',
    'lavfi',
    '-i',
    'aevalsrc=0.25*(sin(2*PI*220*t)+sin(2*PI*277*t)+0.5*sin(2*PI*440*t))*(between(t\\,0.1\\,0.7)+between(t\\,1\\,2.4)):d=2.6',
    '-af',
    'lowpass=1200,aecho=0.6:0.5:60:0.3',
    '-b:a',
    '64k',
    '-bitexact',
    path.join(folder, 'horn.mp3'),
  ]);
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width, height } });
  const show = content =>
    page.setContent(
      `<style>body{margin:0}svg{display:block}</style>${content}`
    );
  for (const [name, picture] of Object.entries(pictures)) {
    await show(picture);
    await page.screenshot({
      path: path.join(folder, `${name}.jpg`),
      type: 'jpeg',
      quality: 86,
    });
  }
  await show(sheet);
  const pdf = await page.pdf({ format: 'A4', printBackground: true });
  // The same file every time.
  fs.writeFileSync(
    path.join(folder, 'paper-boat.pdf'),
    pdf.toString('latin1').replace(/(?<=Date \(D:)\d{14}/g, '20260105080000'),
    'latin1'
  );

  // Five seconds of sea, which begin again where they end.
  const frames = fs.mkdtempSync(path.join(os.tmpdir(), 'foldship-film-'));
  for (let index = 0; index < 100; index += 1) {
    await show(sea((index / 100) * 2 * Math.PI));
    await page.screenshot({
      path: path.join(frames, `${String(index).padStart(3, '0')}.jpg`),
      type: 'jpeg',
      quality: 92,
    });
  }
  execFileSync('ffmpeg', [
    '-y',
    '-v',
    'error',
    '-framerate',
    '20',
    '-i',
    path.join(frames, '%03d.jpg'),
    '-vf',
    'scale=1280:-2',
    '-c:v',
    'libx264',
    '-pix_fmt',
    'yuv420p',
    '-crf',
    '28',
    '-preset',
    'slow',
    '-movflags',
    '+faststart',
    path.join(folder, 'voyage.mp4'),
  ]);
  fs.rmSync(frames, { recursive: true });
  await browser.close();
}

module.exports = { boat, waves };
if (require.main === module) {
  make(path.resolve(process.argv[2])).catch(error => {
    console.error(error);
    process.exit(1);
  });
}
