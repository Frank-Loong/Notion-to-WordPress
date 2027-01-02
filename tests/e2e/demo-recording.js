'use strict';

const { execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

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
    for (let step = 1; step <= 24; step += 1) {
      const eased = 0.5 - Math.cos((step / 24) * Math.PI) / 2;
      this.pointer = {
        x: from.x + (to.x - from.x) * eased,
        y: from.y + (to.y - from.y) * eased,
      };
      await this.page.mouse.move(this.pointer.x, this.pointer.y);
      await this.draw();
      await this.hold(17);
    }
    await this.draw(0.82);
    await this.hold(70);
    await this.draw();
    await target.click();
  }

  save(file, width, quality = 80) {
    const folder = fs.mkdtempSync(path.join(os.tmpdir(), 'foldship-demo-'));
    const list = this.frames.map(({ image, ms }, index) => {
      fs.writeFileSync(path.join(folder, `${index}.png`), image);
      return `file '${index}.png'\nduration ${ms / 1000}`;
    });
    fs.writeFileSync(
      path.join(folder, 'list.txt'),
      `${list.join('\n')}\nfile '${this.frames.length - 1}.png'\n`
    );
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
      `${path.basename(file)}  ${this.frames.length} frames, ${Math.round(fs.statSync(file).size / 1024)} KB`
    );
  }
}

module.exports = { Recording };
