#!/usr/bin/env node
/**
 * Pack the plugin in both editions, with their checksums:
 *
 * - build/notion-to-wordpress-<version>.zip, for the releases on GitHub
 * - build/wordpress-org/foldship.zip, for the plugin directory of WordPress.org
 *
 * The same files always give the same archives, byte by byte.
 */
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { zipSync } = require('fflate');

const root = path.resolve(__dirname, '..');
const name = 'notion-to-wordpress';
const contents = ['LICENSE', 'notion-to-wordpress.php', 'readme.txt', 'uninstall.php', 'admin', 'assets', 'includes', 'languages'];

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

/** @return {{ version: string, archive: Uint8Array }} */
function pack() {
  const { version } = JSON.parse(read('package.json'));
  const files = {};
  for (const file of contents.flatMap(listFiles).sort()) {
    files[`${name}/${file}`] = read(file);
  }
  return { version, archive: zip(files) };
}

/**
 * The same plugin by the rules of WordPress.org: named after the brand, updated by WordPress.org, and
 * without scripts from a CDN. The webhook address and the folder of the logs stay the same, so sites
 * can switch between the editions.
 */
function packForDirectory() {
  const slug = 'foldship';
  const files = {};
  for (const file of contents.flatMap(listFiles).sort()) {
    if (file === 'includes/framework/Updater.php') {
      continue;
    }
    let content = read(file);
    if (/\.(php|js|css|txt|pot?)$/.test(file) && !file.startsWith('assets/vendor/')) {
      let text = content.toString();
      const marks = [...text.matchAll(/\/\/ github:(start|end)$/gm)].map(match => match[1]);
      if (marks.some((mark, index) => mark !== (index % 2 ? 'end' : 'start')) || marks.length % 2) {
        throw new Error(`${file}: every "github:start" needs a "github:end"`);
      }
      text = text
        .replace(/^[\t ]*\/\/ github:start\n[\s\S]*?^[\t ]*\/\/ github:end\n/gm, '')
        .replace(/^ \* Update URI:.*\n/m, '')
        .replace(/notion-to-wordpress(?!\/v1|-logs)/g, slug);
      if (file === 'readme.txt') {
        text = text.replace(/^\* \*\*(A CDN|GitHub)\b.*\n/gm, '');
      }
      content = Buffer.from(text);
    }
    files[`${slug}/${file.replace(name, slug)}`] = content;
  }
  return { slug, archive: zip(files) };
}

if (require.main === module) {
  const { version, archive } = pack();
  const file = `${name}-${version}.zip`;
  const digest = type => crypto.createHash(type).update(archive).digest('hex');
  const folder = path.join(root, 'build');
  fs.mkdirSync(path.join(folder, 'wordpress-org'), { recursive: true });
  fs.writeFileSync(path.join(folder, file), archive);
  fs.writeFileSync(path.join(folder, 'checksums.txt'), `${digest('sha256')}  ${file}\n${digest('md5')}  ${file}\n`);
  const directory = packForDirectory();
  fs.writeFileSync(path.join(folder, 'wordpress-org', `${directory.slug}.zip`), directory.archive);
  console.log(`Built ${file} (${(archive.length / 1024 / 1024).toFixed(2)} MB) and wordpress-org/${directory.slug}.zip`);
}

module.exports = { name, pack, packForDirectory };
