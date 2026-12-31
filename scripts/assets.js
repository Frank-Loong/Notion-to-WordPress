#!/usr/bin/env node
/**
 * Compile the scripts and styles in src to assets/dist.
 *
 * With --watch: again after every change, readable and with source maps.
 */
const path = require('path');
const esbuild = require('esbuild');
const sass = require('sass');

const root = path.resolve(__dirname, '..');
const watch = process.argv.includes('--watch');

const scss = {
  name: 'scss',
  setup(build) {
    build.onLoad({ filter: /\.scss$/ }, ({ path: file }) => {
      const { css, loadedUrls } = sass.compile(file);
      return { contents: css, loader: 'css', watchFiles: loadedUrls.map(url => url.pathname) };
    });
  },
};

// WordPress loads these files by name, each on its own.
const options = {
  absWorkingDir: root,
  entryPoints: {
    'js/admin': 'src/admin/admin.ts',
    'js/content': 'src/frontend/components/Content.ts',
    'js/katex-mermaid': 'src/frontend/components/MathRenderer.ts',
    'css/admin': 'src/styles/admin/admin.scss',
    'css/frontend': 'src/styles/frontend/frontend.scss',
    'css/database': 'src/styles/frontend/database.scss',
  },
  outdir: 'assets/dist',
  bundle: true,
  charset: 'utf8',
  target: ['chrome111', 'edge111', 'firefox113', 'safari16.4', 'ios16.4'],
  minify: !watch,
  sourcemap: watch && 'inline',
  metafile: true,
  logLevel: watch ? 'info' : 'warning',
  plugins: [scss],
};

// The files of Prism's languages expect a global variable.
const code = {
  ...options,
  entryPoints: { 'js/code': 'src/frontend/components/CodeBlocks.ts' },
  inject: ['src/frontend/components/prism.ts'],
};

async function main(build, maxSize) {
  if (watch) {
    await (await esbuild.context(build)).watch();
    return;
  }
  const { outputs } = (await esbuild.build(build)).metafile;
  for (const [file, { bytes }] of Object.entries(outputs)) {
    if (bytes > maxSize) {
      throw new Error(`${file} has ${bytes} bytes, more than ${maxSize}.`);
    }
  }
}

Promise.all([main(options, 60 * 1024), main(code, 110 * 1024)]).catch(error => {
  console.error(error.message);
  process.exitCode = 1;
});
