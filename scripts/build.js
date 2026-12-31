#!/usr/bin/env node
/**
 * Pack the plugin, with checksums:
 *
 * - build/foldship-<version>.zip, for the releases on GitHub
 * - build/notion-to-wordpress-<version>.zip, the same for sites that installed it under its former name:
 *   versions before 2.2 look for this file
 * - build/wordpress-org/foldship.zip, for the plugin directory of WordPress.org
 *
 * The same files always give the same archives, byte by byte.
 */
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { zipSync } = require('fflate');

const root = path.resolve(__dirname, '..');
const name = 'foldship';
const formerName = 'notion-to-wordpress';
const contents = ['LICENSE', 'foldship.php', 'readme.txt', 'uninstall.php', 'admin', 'assets', 'includes', 'languages'];

const read = file => fs.readFileSync(path.join(root, file));

function listFiles(entry) {
  const start = path.join(root, entry);
  if (fs.statSync(start).isFile()) {
    return [entry];
  }
  return fs
    .readdirSync(start, { recursive: true, withFileTypes: true })
    .filter(file => file.isFile())
    .map(file => path.relative(root, path.join(file.parentPath, file.name)).replaceAll('\\', '/'))
    .filter(file => !/(^|\/)(\.|README)/.test(file));
}

/** @param {Record<string, Uint8Array>} files */
function zip(files) {
  // Local noon, because ZIP archives store the local time and start in 1980.
  return zipSync(files, { level: 9, mtime: new Date(1980, 0, 1, 12), os: 3, attrs: 0o100644 << 16 });
}

const version = JSON.parse(read('package.json')).version;

/** @param {string} folder @param {Record<string, Uint8Array>} [more] */
function pack(folder = name, more = {}) {
  const files = { ...more };
  for (const file of contents.flatMap(listFiles)) {
    files[`${folder}/${file}`] = read(file);
  }
  return zip(Object.fromEntries(Object.entries(files).sort(([a], [b]) => (a < b ? -1 : 1))));
}

/** Without what WordPress.org does not accept: its own updates, scripts from a CDN and cURL functions. */
function packForDirectory() {
  const files = {};
  for (const file of contents.flatMap(listFiles).sort()) {
    if (file === 'includes/framework/Updater.php') {
      continue;
    }
    let content = read(file);
    if (/\.(php|txt)$/.test(file)) {
      let text = content.toString();
      const marks = [...text.matchAll(/\/\/ github:(start|end)$/gm)].map(match => match[1]);
      if (marks.some((mark, index) => mark !== (index % 2 ? 'end' : 'start')) || marks.length % 2) {
        throw new Error(`${file}: every "github:start" needs a "github:end"`);
      }
      text = text
        .replace(/^[\t ]*\/\/ github:start\n[\s\S]*?^[\t ]*\/\/ github:end\n/gm, '')
        .replace(/^ \* Update URI:.*\n/m, '');
      if (file === 'readme.txt') {
        text = text.replace(/^\* \*\*(A CDN|GitHub)\b.*\n/gm, '');
      }
      content = Buffer.from(text);
    }
    files[`${name}/${file}`] = content;
  }
  return zip(files);
}

/** @return {Record<string, Uint8Array>} The archives by their path in build. */
function packAll() {
  return {
    [`${name}-${version}.zip`]: pack(),
    [`${formerName}-${version}.zip`]: pack(formerName, { [`${formerName}/${formerName}.php`]: read(`scripts/${formerName}.php`) }),
    [`wordpress-org/${name}.zip`]: packForDirectory(),
  };
}

if (require.main === module) {
  const folder = path.join(root, 'build');
  const checksums = [];
  fs.mkdirSync(path.join(folder, 'wordpress-org'), { recursive: true });
  for (const [file, archive] of Object.entries(packAll())) {
    fs.writeFileSync(path.join(folder, file), archive);
    if (!file.includes('/')) {
      checksums.push(...['sha256', 'md5'].map(type => `${crypto.createHash(type).update(archive).digest('hex')}  ${file}\n`));
    }
    console.log(`Built ${file} (${(archive.length / 1024 / 1024).toFixed(2)} MB)`);
  }
  fs.writeFileSync(path.join(folder, 'checksums.txt'), checksums.join(''));
}

module.exports = { name, formerName, version, packAll };
