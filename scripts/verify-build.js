#!/usr/bin/env node
/** Check the archives in build: one version everywhere, the right files, and the same bytes when packed again. */
const assert = require('assert/strict');
const fs = require('fs');
const path = require('path');
const { unzipSync } = require('fflate');
const { name, formerName, version, packAll } = require('./build');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

try {
  const plugin = read('foldship.php');
  assert.deepEqual(
    {
      'plugin header': plugin.match(/^ \* Version:\s*(.+)$/m)?.[1],
      'plugin constant': plugin.match(/FOLDSHIP_VERSION'\s*,\s*'([^']+)'/)?.[1],
      'package-lock.json': JSON.parse(read('package-lock.json')).version,
      'readme.txt': read('readme.txt').match(/^Stable tag:\s*(.+)$/m)?.[1],
    },
    { 'plugin header': version, 'plugin constant': version, 'package-lock.json': version, 'readme.txt': version },
    'every file must name the same version'
  );

  const archives = packAll();
  for (const [file, archive] of Object.entries(archives)) {
    const packed = path.join(root, 'build', file);
    assert.ok(fs.existsSync(packed), `${packed} is missing: run "npm run build" first`);
    assert.ok(fs.readFileSync(packed).equals(archive), `packing ${file} again gives another archive`);
  }
  const [release, transition, directory] = Object.values(archives).map(archive => unzipSync(archive));

  const entries = Object.keys(release);
  for (const required of [
    'LICENSE',
    'foldship.php',
    'readme.txt',
    'uninstall.php',
    'admin/views/page.php',
    'assets/dist/css/admin.css',
    'assets/dist/css/frontend.css',
    'assets/dist/css/database.css',
    'assets/dist/js/admin.js',
    'assets/dist/js/code.js',
    'assets/dist/js/katex-mermaid.js',
    'assets/vendor/katex/LICENSE',
    'assets/vendor/katex/katex.min.js',
    'assets/vendor/mermaid/LICENSE',
    'assets/vendor/mermaid/mermaid.min.js',
    'assets/vendor/prismjs/LICENSE',
    'includes/framework/Autoloader.php',
    'languages/foldship-zh_CN.mo',
  ]) {
    assert.ok(entries.includes(`${name}/${required}`), `${required} is missing in the archive`);
  }
  const unexpected = entries.filter(entry => !/\.(php|txt|js|css|woff2|svg|png|jpe?g|webp|pot?|mo)$|\/LICENSE$/.test(entry));
  assert.deepEqual(unexpected, [], 'the archive must only contain files that WordPress needs');

  assert.deepEqual(
    Object.keys(transition).sort(),
    [...entries.map(entry => entry.replace(name, formerName)), `${formerName}/${formerName}.php`].sort(),
    'sites with the former name get the same files, and one that points to foldship.php'
  );

  assert.deepEqual(
    Object.keys(directory).sort(),
    entries.filter(entry => entry !== `${name}/includes/framework/Updater.php`).sort(),
    'only the updater is missing for WordPress.org'
  );
  for (const [entry, bytes] of Object.entries(directory)) {
    if (/\.(php|txt)$/.test(entry)) {
      const forbidden = Buffer.from(bytes).toString().match(/Update URI|Updater|github:(start|end)|jsdelivr|unpkg|cdnjs|curl_/i);
      assert.ok(!forbidden, `${entry} still has "${forbidden?.[0]}"`);
    }
  }
  console.log(`Verified ${Object.keys(archives).join(', ')}`);
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
}
