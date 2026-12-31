#!/usr/bin/env node
/** Check the archives in build: one version everywhere, the right files, and the same bytes when packed again. */
const assert = require('assert/strict');
const fs = require('fs');
const path = require('path');
const { unzipSync } = require('fflate');
const { name, pack, packForDirectory } = require('./build');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

try {
  const { version, archive } = pack();
  const plugin = read('notion-to-wordpress.php');
  assert.deepEqual(
    {
      'plugin header': plugin.match(/^ \* Version:\s*(.+)$/m)?.[1],
      'plugin constant': plugin.match(/NOTION_TO_WORDPRESS_VERSION'\s*,\s*'([^']+)'/)?.[1],
      'package-lock.json': JSON.parse(read('package-lock.json')).version,
      'readme.txt': read('readme.txt').match(/^Stable tag:\s*(.+)$/m)?.[1],
    },
    { 'plugin header': version, 'plugin constant': version, 'package-lock.json': version, 'readme.txt': version },
    'every file must name the same version'
  );

  const file = path.join(root, 'build', `${name}-${version}.zip`);
  assert.ok(fs.existsSync(file), `${file} is missing: run "npm run build" first`);
  assert.ok(fs.readFileSync(file).equals(archive), 'packing the files again gives another archive');

  const entries = Object.keys(unzipSync(archive));
  for (const required of [
    'LICENSE',
    'notion-to-wordpress.php',
    'readme.txt',
    'uninstall.php',
    'admin/views/page.php',
    'assets/dist/css/admin.css',
    'assets/dist/css/frontend.css',
    'assets/dist/js/admin.js',
    'assets/dist/js/code.js',
    'assets/dist/js/katex-mermaid.js',
    'assets/vendor/katex/LICENSE',
    'assets/vendor/katex/katex.min.js',
    'assets/vendor/mermaid/LICENSE',
    'assets/vendor/mermaid/mermaid.min.js',
    'assets/vendor/prismjs/LICENSE',
    'includes/framework/Autoloader.php',
    'languages/notion-to-wordpress-zh_CN.mo',
  ]) {
    assert.ok(entries.includes(`${name}/${required}`), `${required} is missing in the archive`);
  }
  const unexpected = entries.filter(entry => !/\.(php|txt|js|css|woff2|svg|png|jpe?g|webp|pot?|mo)$|\/LICENSE$/.test(entry));
  assert.deepEqual(unexpected, [], 'the archive must only contain files that WordPress needs');

  const directory = packForDirectory();
  const packed = path.join(root, 'build', 'wordpress-org', `${directory.slug}.zip`);
  assert.ok(fs.readFileSync(packed).equals(directory.archive), 'packing the edition for WordPress.org again gives another archive');
  const files = Object.entries(unzipSync(directory.archive)).filter(([entry]) => !entry.includes('/assets/vendor/'));
  assert.equal(files.length, entries.filter(entry => !entry.includes('/assets/vendor/')).length - 1, 'only the updater is left out');
  for (const [entry, bytes] of files) {
    const text = Buffer.from(bytes).toString();
    const forbidden = text.match(/Update URI|Updater|github:(start|end)|jsdelivr|unpkg|cdnjs/i);
    assert.ok(!forbidden || entry.endsWith('.pot') || entry.endsWith('.po') || entry.endsWith('.mo'), `${entry} still has "${forbidden?.[0]}"`);
  }
  console.log(`Verified ${path.basename(file)} and wordpress-org/${directory.slug}.zip: ${entries.length} and ${Object.keys(unzipSync(directory.archive)).length} files`);
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
}
