#!/usr/bin/env node
/**
 * Build the website into build/site.
 *
 * With SITE_PREVIEW set to anything, for another host without the Worker: links go straight
 * to the demos, and search engines are told to stay away.
 */
import fs from 'node:fs';
import path from 'node:path';
import { pages } from './text.mjs';
import { demos } from './worker.mjs';

const site = import.meta.dirname;
const root = path.dirname(site);
const out = path.join(root, 'build/site');
const preview = Boolean(process.env.SITE_PREVIEW);
const origin = 'https://foldship.frankloong.com';
const assetPrefix = preview ? 'assets/' : '/assets/';

const download = 'https://github.com/Frank-Loong/Foldship/releases/latest';
const logo = fs.readFileSync(path.join(root, 'assets/icon.svg'), 'utf8').trim();

const css = `
@font-face{font-family:Inter;font-weight:700;font-display:swap;src:url(${assetPrefix}inter-700.woff2) format("woff2")}
:root{color-scheme:light;--ink:#3b130c;--soft:#74453a;--sky:#fddbcb;--haze:#feece0;--sea:#24709a;--deep:#174e6e;--red:#cf3420}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--sky);color:var(--ink);font:17px/1.6 system-ui,-apple-system,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;-webkit-text-size-adjust:100%}
h1,h2,h3,.brand{font-family:Inter,system-ui,"PingFang SC","Microsoft YaHei",sans-serif;font-weight:700;line-height:1.1;letter-spacing:-.025em;margin:0;text-wrap:balance}
:lang(zh) :is(h1,h2,h3){letter-spacing:0;line-height:1.25}
h1{font-size:clamp(34px,3.9vw,50px)}h2{font-size:clamp(28px,3.4vw,42px)}h3{font-size:20px;letter-spacing:-.01em}
p{margin:0}a{color:inherit;text-underline-offset:3px}
a:focus-visible,button:focus-visible{outline:3px solid #fff;outline-offset:2px;box-shadow:0 0 0 7px var(--ink)}
code{font-size:.9em;overflow-wrap:anywhere}
.in{max-width:1200px;margin-inline:auto;padding-inline:clamp(16px,4vw,40px)}
header{display:flex;flex-wrap:wrap;align-items:center;gap:6px 24px;padding-block:14px}
.brand{display:flex;align-items:center;gap:10px;font-size:22px;margin-inline-end:auto;text-decoration:none}
.brand svg{width:36px;height:36px}
header a:not(.brand){padding-block:10px;font-size:16px;text-decoration:none;white-space:nowrap}header a:hover{text-decoration:underline}
.top{display:grid;grid-template-columns:1.08fr 1fr;gap:20px 32px;align-items:center;padding-block:clamp(20px,3.5vw,44px) clamp(20px,3vw,36px)}
.lead{font-size:19px;line-height:1.5}
.go{display:flex;flex-wrap:wrap;gap:12px;margin-block:20px 14px}
.go a{display:inline-flex;align-items:center;min-height:48px;padding:10px 16px;border-radius:12px;background:#fff;color:var(--ink);font-size:16px;font-weight:600;text-decoration:none;white-space:nowrap}
.go a:first-child{background:var(--red);color:#fff}.go a:hover{text-decoration:underline}
.note{font-size:15px;color:var(--soft)}
.film{position:relative;margin:0}
.film img{display:block;width:100%;height:auto}
.film button{position:absolute;right:12px;bottom:12px;width:44px;height:44px;padding:0;border:6px solid #0000;border-radius:50%;background:var(--ink) padding-box;color:#fff;cursor:pointer}
.film svg{display:block;width:16px;height:16px;margin:auto;fill:currentColor}
.film [data-playing=true] .play,.film [data-playing=false] .pause{display:none}
.hero .film{background:linear-gradient(var(--sky),var(--haze))}
.hero .film>*{--side:max(0px,50% - 600px);margin-inline:var(--side)}.hero .film button{margin:0;right:calc(var(--side) + 12px)}
.hero picture{display:block;aspect-ratio:1600/785;overflow:hidden;-webkit-mask:linear-gradient(90deg,#0000,#000 1.2%,#000 98.8%,#0000);mask:linear-gradient(90deg,#0000,#000 1.2%,#000 98.8%,#0000),linear-gradient(#0000,#000 3%,#000 97%,#0000);mask-composite:intersect}
.waves{display:block;position:relative;width:100%;height:clamp(64px,8vw,110px);margin-top:-1px;background:var(--haze);overflow:hidden}
.waves svg{position:absolute;bottom:-1px;left:0;width:100%;height:60%}
.waves .boat{left:8%;bottom:30%;width:clamp(44px,5vw,70px);height:auto;animation:sail 60s linear infinite alternate}
@keyframes sail{to{transform:translateX(78vw)}}
.sea{background:var(--sea);color:#fff;padding-block:clamp(36px,5vw,72px) clamp(48px,6vw,88px)}
.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:36px 40px;margin-top:36px}
.grid>*{border-top:2px solid;padding-top:16px}.grid p{margin-top:8px}
.sheet{margin-top:clamp(40px,5vw,72px);padding:clamp(20px,3vw,40px);border-radius:16px;background:#fff;color:var(--ink)}
.sheet .note{margin-block:10px 20px}
table{width:100%;border-collapse:collapse;table-layout:fixed;font-size:16px;line-height:1.45}
th,td{padding:12px 14px;text-align:start;vertical-align:top;border-top:1px solid #ecd5ca}
thead th{border:0;font-size:17px}tr>:first-child{width:19%;padding-inline-start:0}
tr>:nth-child(2){background:#ffece3;font-weight:600}thead th:nth-child(2){border-radius:10px 10px 0 0}tbody tr:last-child>:nth-child(2){border-radius:0 0 10px 10px}
.views{background:#fff6ef;padding-block:clamp(48px,6vw,88px)}
.pair{display:grid;grid-template-columns:5fr 7fr;gap:28px 56px;align-items:center}
.pair p{margin-top:16px;max-width:60ch}
.views .film{border-radius:16px;overflow:hidden;border:1px solid #f0d5c7;background:#fff}
.views h2+.grid{margin-top:28px}.family{margin-top:clamp(48px,6vw,88px)}
.start{background:var(--sky);padding-block:clamp(48px,6vw,88px)}
.start .pair{grid-template-columns:1.05fr 1fr;gap:28px 40px;align-items:start}
ol{margin:0;padding:0;list-style:none;counter-reset:n}
li{counter-increment:n;display:grid;grid-template-columns:44px 1fr;padding-block:16px;border-top:2px solid var(--ink)}
li::before{content:counter(n);font:700 24px/1.15 Inter,sans-serif;color:var(--red)}
footer{background:var(--deep);color:#fff;padding-block:32px;font-size:15px}
footer .in{display:grid;grid-template-columns:auto 1fr;gap:12px 48px}footer nav{display:flex;flex-wrap:wrap;gap:4px 20px}footer p{max-width:75ch}
@media(max-width:900px){.grid{grid-template-columns:1fr 1fr}.pair,.start .pair{grid-template-columns:1fr}}
@media(max-width:760px){thead{display:none}tr{display:block;padding-block:14px;border-top:2px solid var(--ink)}tr>:first-child{width:auto}
tbody th,td{display:block;border:0;padding:6px 0}td{display:grid;grid-template-columns:7.5em 1fr;gap:12px}td::before{content:attr(data-tool);font-weight:400;color:var(--soft)}tr>:nth-child(2),tbody tr:last-child>:nth-child(2){padding-inline:8px;margin-inline:-8px;border-radius:8px}
.film button{width:38px;height:38px;right:8px;bottom:8px;border-width:4px}.hero .film button{right:calc(var(--side) + 8px)}
.top,.grid,footer .in{grid-template-columns:1fr}header{gap:4px 16px}.grid{gap:28px}}
@media(max-width:560px){.brand{width:100%}header a:not(.brand){padding-block:6px;font-size:15px}}
@media(prefers-reduced-motion:reduce){.boat{animation:none!important}}
`.trim();

const script = `
{
  // Hand the channel of this visit on to the demo links and the other language.
  const ref = new URLSearchParams(location.search).get('ref');
  if (ref) for (const link of document.querySelectorAll('[data-ref]')) link.search = new URLSearchParams({ ref });

  const calm = matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.connection?.saveData;
  for (const film of document.querySelectorAll('.film')) {
    const [avif, image, button] = ['source', 'img', 'button'].map(name => film.querySelector(name));
    const still = image.getAttribute('src');
    const show = playing => {
      if (avif) playing ? (avif.srcset = avif.dataset.film) : avif.removeAttribute('srcset');
      image.src = playing ? image.dataset.film : still;
      button.dataset.playing = playing;
      button.ariaLabel = button.title = playing ? button.dataset.pause : button.dataset.play;
    };
    show(false);
    button.hidden = false;
    button.onclick = () => show(button.dataset.playing === 'false');
    // The films are large: start once the page is complete and the film is in sight.
    if (!calm) addEventListener('load', () => new IntersectionObserver((entries, observer) => {
      if (entries.some(entry => entry.isIntersecting)) { observer.disconnect(); show(true); }
    }).observe(film));
  }
}`.trim();

const waves = `<div class="waves" aria-hidden="true">
<svg viewBox="0 0 1440 100" preserveAspectRatio="none"><path fill="#81b7c7" d="M0 30Q90 5 180 22T360 22 540 22 720 22 900 22 1080 22 1260 22 1440 22V100H0Z"/></svg>
<svg class="boat" viewBox="10 24 108 76"><path fill="#fff" d="M64 26 39 71l25 9.5Z"/><path fill="#f5b9a8" d="M64 26v54.5L89 71Z"/><path fill="#ffe3da" d="m12 58 52 20v20H38.2a6 6 0 0 1-5.1-2.8Z"/><path fill="#fff" d="M116 58 64 78v20h25.8a6 6 0 0 0 5.1-2.8Z"/></svg>
<svg viewBox="0 0 1440 100" preserveAspectRatio="none"><path fill="#24709a" d="M0 52Q120 74 240 56T480 56 720 56 960 56 1200 56 1440 56V100H0Z"/></svg>
</div>`;

const attribute = text => text.replaceAll('&', '&amp;').replaceAll('"', '&quot;');

function film(t, name, alt, [width, height], avif) {
  const poster = `<img src="${assetPrefix}${name}-poster${t.suffix}.webp" data-film="${assetPrefix}${name}${t.suffix}.webp" alt="${attribute(alt)}" width="${width}" height="${height}"${name === 'hero' ? ' fetchpriority="high"' : ' loading="lazy"'}>`;
  // AVIF files cannot be shown in a preview.
  const source = avif && !preview ? `<source type="image/avif" data-film="${assetPrefix}${name}${t.suffix}.avif">` : '';
  return `<figure class="film"><picture>${source}${poster}</picture><button type="button" hidden data-play="${t.play}" data-pause="${t.pause}"><svg viewBox="0 0 20 20" aria-hidden="true"><path class="play" d="M6 3v14l11-7Z"/><path class="pause" d="M5 3h3.5v14H5Zm6.5 0H15v14h-3.5Z"/></svg></button></figure>`;
}

const list = items => `<div class="grid">${items.map(([title, text]) => `<div><h3>${title}</h3><p>${text}</p></div>`).join('\n')}</div>`;

function compare([head, ...rows]) {
  const [corner, ...tools] = head;
  return `<table><thead><tr><th scope="col">${corner}</th>${tools.map(tool => `<th scope="col">${tool}</th>`).join('')}</tr></thead><tbody>
${rows
  .map(([name, ...cells]) => `<tr><th scope="row">${name}</th>${cells.map((cell, index) => `<td data-tool="${tools[index].replace(/<[^>]+>/g, '')}">${cell}</td>`).join('')}</tr>`)
  .join('\n')}</tbody></table>`;
}

function page(t) {
  const other = Object.values(pages).find(one => one !== t);
  const demoLinks = t.demos
    .map(([short, label]) => (preview ? `<a href="${attribute(demos[short])}">${label}</a>` : `<a href="${short}?ref=home" data-ref rel="nofollow">${label}</a>`))
    .join('\n');
  const go = `<div class="go">${demoLinks}\n<a href="${download}">${t.download}</a></div>`;
  const nav = `${t.nav.map(([label, url]) => `<a href="${url}">${label}</a>`).join('\n')}
<a href="${preview ? other.file : other.path}"${preview ? '' : ' data-ref'} lang="${t.other.lang}" hreflang="${t.other.lang}">${t.other.label}</a>`;
  const address = preview
    ? '<meta name="robots" content="noindex">'
    : `<link rel="canonical" href="${origin}${t.path}">
${Object.values(pages).map(one => `<link rel="alternate" hreflang="${one.lang}" href="${origin}${one.path}">`).join('\n')}
<meta property="og:url" content="${origin}${t.path}">
<meta property="og:image" content="${origin}/assets/social.png">
<meta name="twitter:card" content="summary_large_image">`;

  return `<!DOCTYPE html>
<html lang="${t.lang}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>${t.title}</title>
<meta name="description" content="${attribute(t.description)}">
<meta property="og:type" content="website">
<meta property="og:title" content="${attribute(t.title)}">
<meta property="og:description" content="${attribute(t.description)}">
${address}
<link rel="icon" href="${assetPrefix}icon.svg" type="image/svg+xml">
<link rel="preload" href="${assetPrefix}inter-700.woff2" as="font" type="font/woff2" crossorigin>
<style>${css}</style>
</head>
<body>
<header class="in"><a class="brand" href="${preview ? t.file : t.path}">${logo}Foldship</a>
${nav}</header>
<main>
<div class="hero">
<div class="in top"><h1>${t.heading}</h1>
<div><p class="lead">${t.lead}</p>
${go}
<p class="note">${t.demoNote}</p></div></div>
${film(t, 'hero', t.heroAlt, [1600, 900], true)}
${waves}
</div>
<section class="sea"><div class="in"><h2>${t.featuresHeading}</h2>
${list(t.features)}
<div class="sheet"><h2>${t.compareHeading}</h2><p class="note">${t.compareNote}</p>
${compare(t.compare)}</div></div></section>
<section class="views"><div class="in"><div class="pair"><div><h2>${t.viewsHeading}</h2><p>${t.viewsText}</p></div>
${film(t, 'views', t.viewsAlt, [1200, 820], false)}</div>
<h2 class="family">${t.familyHeading}</h2>
${list(t.family.map(([name, url, text]) => [`<a href="${url}">${name}</a>`, text]))}</div></section>
<section class="start"><div class="in pair"><div><h2>${t.startHeading}</h2>${go}</div>
<ol>${t.steps.map(step => `<li><span>${step}</span></li>`).join('\n')}</ol></div></section>
</main>
<footer><div class="in"><nav>${nav}
<a href="https://github.com/Frank-Loong/Foldship/blob/main/LICENSE">${t.license}</a></nav><p>${t.legal}</p></div></footer>
<script>${script}</script>
</body>
</html>
`;
}

fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(path.join(out, 'assets'), { recursive: true });
fs.cpSync(path.join(site, 'assets'), path.join(out, 'assets'), { recursive: true });
const copy = (from, to) => fs.copyFileSync(path.join(root, from), path.join(out, 'assets', to));
copy('assets/icon.svg', 'icon.svg');
copy('images/social-preview.png', 'social.png');

for (const t of Object.values(pages)) {
  fs.writeFileSync(path.join(out, t.file), page(t));
  copy(`images/hero${t.images}.webp`, `hero${t.suffix}.webp`);
  copy(`images/demo-views${t.images}.webp`, `views${t.suffix}.webp`);
  if (!preview) {
    copy(`images/hero${t.images}.avif`, `hero${t.suffix}.avif`);
  }
}

if (!preview) {
  const missing = `<!DOCTYPE html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Page not found · 页面不存在 · Foldship</title><body style="margin:15vh auto;max-width:30em;padding:0 16px;font:17px/1.6 system-ui;background:#fddbcb;color:#3b130c"><h1>Page not found / 页面不存在</h1><p><a href="/" style="color:inherit">Foldship</a> · <a href="/zh" lang="zh-CN" style="color:inherit">中文</a></p></body></html>\n`;
  fs.writeFileSync(path.join(out, '404.html'), missing);
  fs.writeFileSync(path.join(out, '_headers'), '/*\n  X-Content-Type-Options: nosniff\n  Referrer-Policy: strict-origin-when-cross-origin\n/assets/*\n  Cache-Control: public, max-age=86400\n');
  // The short links are for people: crawlers would only blur the count.
  fs.writeFileSync(path.join(out, 'robots.txt'), `User-agent: *\nDisallow: /demo\nSitemap: ${origin}/sitemap.xml\n`);
  const urls = Object.values(pages).map(one => `<url><loc>${origin}${one.path}</loc></url>`).join('');
  fs.writeFileSync(path.join(out, 'sitemap.xml'), `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${urls}</urlset>\n`);
}
console.log(`Built the website${preview ? ' as a preview' : ''}`);
