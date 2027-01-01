#!/usr/bin/env node
/**
 * The pictures of the documentation, taken from the real plugin in English and Chinese,
 * and those for WordPress.org, in the folder .wordpress-org next to them.
 *
 *   tests/e2e/run.sh --demo images
 *
 * Needs what browser.js needs, and ffmpeg with WebP. The content is in demo.php.
 */
'use strict';

const { execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright');

const site = process.env.FOLDSHIP_TEST_BASE_URL;
const root = path.resolve(__dirname, '../..');
const images = path.resolve(process.argv[2] || 'images');
const directory = '../.wordpress-org';
const languages = { en: '', zh: '-zh_CN' };
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));

/** A film, frame by frame, with a drawn pointer. */
class Recording {
  constructor(page, clip) {
    this.page = page;
    this.clip = clip;
    this.frames = [];
    this.pointer = { x: clip.x + clip.width * 0.6, y: clip.y + clip.height * 0.75 };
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
          pointer.style.cssText = 'position:fixed;left:0;top:0;z-index:999999;pointer-events:none;transform-origin:0 0';
          document.body.append(pointer);
        }
        pointer.style.transform = `translate(${x - 5}px, ${y - 2}px) scale(${size})`;
      },
      { ...this.pointer, size: scale }
    );
  }

  async hold(ms) {
    this.frames.push({ image: await this.page.screenshot({ clip: this.clip, animations: 'allow' }), ms });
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
    const to = { x: box.x + Math.min(box.width / 2, 160), y: box.y + box.height / 2 };
    for (let step = 1; step <= 9; step += 1) {
      const eased = 0.5 - Math.cos((step / 9) * Math.PI) / 2;
      this.pointer = { x: from.x + (to.x - from.x) * eased, y: from.y + (to.y - from.y) * eased };
      await this.page.mouse.move(this.pointer.x, this.pointer.y);
      await this.draw();
      await this.hold(35);
    }
    await this.draw(0.82);
    await this.hold(70);
    await this.draw();
    await target.click();
  }

  save(name, width) {
    const folder = fs.mkdtempSync(path.join(os.tmpdir(), 'foldship-demo-'));
    const list = this.frames.map(({ image, ms }, index) => {
      fs.writeFileSync(path.join(folder, `${index}.png`), image);
      return `file '${index}.png'\nduration ${ms / 1000}`;
    });
    fs.writeFileSync(path.join(folder, 'list.txt'), `${list.join('\n')}\nfile '${this.frames.length - 1}.png'\n`);
    const file = path.join(images, `${name}.webp`);
    execFileSync('ffmpeg', ['-y', '-v', 'error', '-f', 'concat', '-i', path.join(folder, 'list.txt'), '-vf', `scale=${width}:-2:flags=lanczos`, '-fps_mode', 'vfr', '-c:v', 'libwebp_anim', '-quality', '80', '-compression_level', '5', '-loop', '0', file]);
    fs.rmSync(folder, { recursive: true });
    console.log(`${name}.webp  ${this.frames.length} frames, ${Math.round(fs.statSync(file).size / 1024)} KB`);
  }
}

async function still(name, image, width) {
  const file = path.join(images, name);
  if (!width) fs.writeFileSync(file, image);
  else execFileSync('ffmpeg', ['-y', '-v', 'error', '-i', '-', '-vf', `scale=${width}:-2:flags=lanczos`, ...(name.endsWith('.png') ? [] : ['-c:v', 'libwebp', '-quality', '88']), file], { input: image });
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
  await page.waitForFunction(() => [...document.querySelectorAll('.notion-equation, pre.mermaid')].every(node => node.dataset.rendered || !node.offsetParent));
  await pause(300);
}

/** Screenshots in frames of a browser, on the color of the icon. */
function composition(windows, { width, height, title = '', text = '', header = '' }) {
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

async function take(browser, language) {
  const suffix = languages[language];
  const demo = JSON.parse(execFileSync('php', [path.join(__dirname, 'run.php'), '--demo', language], { encoding: 'utf8' }));
  const context = await browser.newContext({ viewport: { width: 1280, height: 760 }, deviceScaleFactor: 2, colorScheme: 'light' });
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
    return { x: Math.ceil(box.x), y: Math.max(0, Math.ceil(box.y)), width: Math.floor(box.width), height: 660 };
  };
  const setup = new Recording(page, await area());
  await setup.draw();
  await setup.hold(900);
  await setup.click(page.locator('#foldship-setup-key'));
  await setup.hold(250);
  await page.fill('#foldship-setup-key', demo.key);
  const source = page.locator('#foldship-setup-sources .foldship-source').first();
  await source.waitFor();
  await setup.hold(900);
  await setup.click(source);
  await setup.hold(700);
  await setup.click(page.locator('#foldship-setup-start'));
  await setup.watch(() => page.isVisible('#foldship-status[data-result=completed]'));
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
  await page.waitForFunction(() => document.querySelector('.foldship-mapping:has(#status_publish) .is-matched'));
  await page.evaluate(() => document.getElementById('status_publish').closest('section').scrollIntoView({ block: 'center' }));
  await pause(300);
  await still(`settings-fields${suffix}.png`, await page.screenshot({ clip: await area() }));

  // The webhook connects by itself. A real site has a public address with HTTPS.
  await page.click('#foldship-tab-sync');
  await page.setViewportSize({ width: 1280, height: 640 });
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await pause(300);
  const webhook = await page.inputValue('#webhook_url');
  await page.evaluate(address => {
    document.getElementById('webhook_url').value = address;
    document.querySelector('#webhook_url').closest('li').querySelector('.is-warning')?.remove();
  }, webhook.replace(/^.*(?=\/foldship\/v1)/, 'https://example.com/wp-json'));
  const live = new Recording(page, { ...(await area()), y: 32, height: 608 });
  await live.draw();
  await live.hold(900);
  await live.click(page.locator('#webhook_enabled'));
  await live.play(5, 60);
  const distance = await page.locator('#foldship-webhook').evaluate(node => node.getBoundingClientRect().top - 250);
  for (let step = 0; step < 10; step += 1) {
    await page.evaluate(by => window.scrollBy(0, by), distance / 10);
    await live.hold(40);
  }
  await live.hold(1500);
  await page.request.post(webhook, { data: { verification_token: 'secret_7Qm2xVbTq9LrKe4WzN8sYpHd' } });
  await live.watch(async () => (await page.inputValue('#verification_token')) !== '', 200);
  await live.play(5, 60);
  await live.hold(2600);
  live.save(`demo-webhook${suffix}`, 1200);
  await page.addStyleTag({ content: '#demo-pointer, #foldship-toast { display: none !important }' });
  const connected = await page.screenshot({ clip: live.clip });
  await page.setViewportSize({ width: 1280, height: 760 });

  // The published pages. Themes differ in width; this one is a little wider than the default.
  const links = JSON.parse(execFileSync('php', [path.join(__dirname, 'run.php'), '--links', demo.article, demo.views], { encoding: 'utf8' }));
  execFileSync('php', [path.join(__dirname, 'run.php'), '--export', language]);
  const reader = await browser.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, colorScheme: 'light' });
  const visit = async link => {
    const post = await reader.newPage();
    await post.goto(link, { waitUntil: 'load' });
    await post.addStyleTag({ content: ':root, body { --wp--style--global--content-size: 860px !important } .wp-block-search { display: none !important }' });
    await settle(post);
    return post;
  };
  const article = await visit(links[0]);
  const plan = await visit(links[1]);
  const published = await article.screenshot({ fullPage: true, clip: { x: 0, y: 130, width: 1280, height: 1800 } });
  await still(`published-page${suffix}.webp`, published, 1600);

  const database = plan.locator('.notion-database').first();
  const tabs = database.getByRole('tab');
  await database.evaluate(node => window.scrollTo(0, node.getBoundingClientRect().top + window.scrollY - 24));
  await pause(200);
  const place = await database.boundingBox();
  const board = await plan.screenshot({ clip: { x: 0, y: 0, width: 1280, height: 760 } });
  const views = new Recording(plan, { x: Math.floor(place.x - 24), y: 0, width: Math.ceil(place.width + 48), height: 620 });
  await views.draw();
  await views.hold(1500);
  for (const index of [1, 2, 3, 5, 8]) {
    await views.click(tabs.nth(index));
    await pause(350);
    await views.hold(1700);
  }
  views.save(`demo-views${suffix}`, 1200);

  const canvas = await context.newPage();
  const compose = async (name, windows, options) => {
    await canvas.setViewportSize({ width: options.width, height: options.height });
    await canvas.setContent(composition(windows, options));
    await still(name, await canvas.screenshot(), options.width * (options.scale || 1.6));
  };
  const top = await article.screenshot({ clip: { x: 0, y: 0, width: 1280, height: 1000 } });
  await compose(`hero${suffix}.webp`, [{ image: top, style: 'left: 70px; top: 60px; width: 760px' }, { image: overview, style: 'right: 60px; bottom: 60px; width: 660px' }], { width: 1280, height: 720 });
  if (language === 'en') {
    await compose('social-preview.png', [{ image: top, style: 'left: 640px; top: 70px; width: 720px' }], { width: 1280, height: 640, scale: 1, title: 'Foldship', text: 'Write in Notion.<br>Publish on WordPress.' });

    fs.mkdirSync(path.join(images, directory), { recursive: true });
    fs.copyFileSync(path.join(root, 'assets/icon.svg'), path.join(images, directory, 'icon.svg'));
    await canvas.setViewportSize({ width: 256, height: 256 });
    await canvas.setContent(`<body style="margin:0"><style>svg{display:block;width:256px}</style>${fs.readFileSync(path.join(root, 'assets/icon.svg'), 'utf8')}`);
    const icon = await canvas.screenshot({ omitBackground: true });
    for (const size of [128, 256]) await still(`${directory}/icon-${size}x${size}.png`, icon, size);
    for (const scale of [1, 2]) {
      await compose(`${directory}/banner-${772 * scale}x${250 * scale}.png`, [{ image: top, style: 'left: 400px; top: 34px; width: 420px' }], { width: 772, height: 250, scale, title: 'Foldship', text: 'Write in Notion.<br>Publish on WordPress.', header: 'zoom: .5; top: 116px' });
    }
    const screenshots = [connection, overview, board, published, connected];
    for (const [index, image] of screenshots.entries()) await still(`${directory}/screenshot-${index + 1}.png`, image, 1600);
  }
  await reader.close();
  await context.close();
}

// One language at a time, because both use the same site.
(async () => {
  const browser = await chromium.launch();
  try {
    for (const language of Object.keys(languages)) await take(browser, language);
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
