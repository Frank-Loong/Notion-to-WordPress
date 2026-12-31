#!/usr/bin/env node
/**
 * Pack the plugin: build/notion-to-wordpress-<version>.zip and its checksums.
 *
 * The same files always give the same archive, byte by byte.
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

/** @return {{ version: string, archive: Uint8Array }} */
function pack() {
  const { version } = JSON.parse(read('package.json'));
  const files = {};
  for (const file of contents.flatMap(listFiles).sort()) {
    files[`${name}/${file}`] = read(file);
  }
  // Local noon, because ZIP archives store the local time and start in 1980.
  const archive = zipSync(files, { level: 9, mtime: new Date(1980, 0, 1, 12), os: 3, attrs: 0o100644 << 16 });
  return { version, archive };
}

if (require.main === module) {
  const { version, archive } = pack();
  const file = `${name}-${version}.zip`;
  const digest = type => crypto.createHash(type).update(archive).digest('hex');
  const folder = path.join(root, 'build');
  fs.mkdirSync(folder, { recursive: true });
  fs.writeFileSync(path.join(folder, file), archive);
  fs.writeFileSync(path.join(folder, 'checksums.txt'), `${digest('sha256')}  ${file}\n${digest('md5')}  ${file}\n`);
  console.log(`Built ${file} (${(archive.length / 1024 / 1024).toFixed(2)} MB)`);
}

module.exports = { name, pack };
