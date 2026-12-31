#!/usr/bin/env node
/**
 * Copy the libraries that visitors load from npm to assets/vendor.
 *
 * package.json pins their versions, so `npm audit` reports known problems in them.
 */
const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const target = path.join(root, 'assets', 'vendor');
const files = {
  // Every supported browser reads WOFF2, the first format in the styles.
  katex: ['LICENSE', 'dist/katex.min.css', 'dist/katex.min.js', 'dist/contrib/mhchem.min.js', 'dist/fonts/*.woff2'],
  mermaid: ['LICENSE', 'dist/mermaid.min.js'],
  // Its code is part of assets/dist/js/code.js.
  prismjs: ['LICENSE'],
};
const frontend = fs.readFileSync(path.join(root, 'includes/framework/Frontend.php'), 'utf8');
const copied = new Set();

for (const [library, patterns] of Object.entries(files)) {
  const source = path.join(root, 'node_modules', library);
  const { version } = JSON.parse(fs.readFileSync(path.join(source, 'package.json'), 'utf8'));
  if (library !== 'prismjs' && !new RegExp(`'${library}'\\s*=> '${version}'`).test(frontend)) {
    throw new Error(`Frontend.php must name ${library} ${version}: a CDN serves the version named there.`);
  }
  for (const file of fs.globSync(patterns, { cwd: source })) {
    const copy = path.join(target, library, file.replace(/^dist[\\/](contrib[\\/])?/, ''));
    fs.mkdirSync(path.dirname(copy), { recursive: true });
    fs.copyFileSync(path.join(source, file), copy);
    copied.add(copy);
  }
}

const unknown = fs
  .readdirSync(target, { recursive: true, withFileTypes: true })
  .filter(entry => entry.isFile())
  .map(entry => path.join(entry.parentPath, entry.name))
  .filter(file => !copied.has(file));
if (unknown.length) {
  throw new Error(`Not part of the libraries any more: ${unknown.join(', ')}`);
}
