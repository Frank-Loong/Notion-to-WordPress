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
const MAX_SIZE = 60 * 1024;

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
    'js/katex-mermaid': 'src/frontend/components/MathRenderer.ts',
    'css/admin': 'src/styles/admin/admin.scss',
    'css/frontend': 'src/styles/frontend/frontend.scss',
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

async function main() {
  if (watch) {
    await (await esbuild.context(options)).watch();
    return;
  }
  const { outputs } = (await esbuild.build(options)).metafile;
  for (const [file, { bytes }] of Object.entries(outputs)) {
    if (bytes > MAX_SIZE) {
      throw new Error(`${file} has ${bytes} bytes, more than ${MAX_SIZE}.`);
    }
  }
}

main().catch(error => {
  console.error(error.message);
  process.exitCode = 1;
});
