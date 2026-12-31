const path = require('path');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');
const TerserPlugin = require('terser-webpack-plugin');
const ForkTsCheckerWebpackPlugin = require('fork-ts-checker-webpack-plugin');

const isDevelopment = process.env.NODE_ENV !== 'production';

/** An entry that only has styles still gets an empty script; do not ship it. */
class RemoveEmptyScripts {
  constructor(names) {
    this.names = names;
  }

  apply(compiler) {
    compiler.hooks.thisCompilation.tap('RemoveEmptyScripts', compilation => {
      compilation.hooks.processAssets.tap(
        {
          name: 'RemoveEmptyScripts',
          stage: compiler.webpack.Compilation.PROCESS_ASSETS_STAGE_SUMMARIZE,
        },
        () => this.names.forEach(name => compilation.deleteAsset(name))
      );
    });
  }
}

// WordPress loads these files by name, each on its own: no shared chunks, no runtime file.
module.exports = {
  mode: isDevelopment ? 'development' : 'production',
  target: 'browserslist',
  entry: {
    admin: './src/admin/admin.ts',
    frontend: './src/styles/frontend/frontend.scss',
    'katex-mermaid': './src/frontend/components/MathRenderer.ts',
  },
  output: {
    path: path.resolve(__dirname, 'assets/dist'),
    filename: 'js/[name].js',
    clean: true,
  },
  resolve: { extensions: ['.ts', '.js'] },
  module: {
    rules: [
      { test: /\.ts$/, exclude: /node_modules/, use: 'babel-loader' },
      {
        test: /\.scss$/,
        use: [
          MiniCssExtractPlugin.loader,
          'css-loader',
          'postcss-loader',
          'sass-loader',
        ],
      },
    ],
  },
  plugins: [
    new ForkTsCheckerWebpackPlugin(),
    new MiniCssExtractPlugin({ filename: 'css/[name].css' }),
    new RemoveEmptyScripts(['js/frontend.js']),
  ],
  optimization: {
    minimize: !isDevelopment,
    // Sass already writes compressed styles.
    minimizer: [new TerserPlugin({ extractComments: false })],
  },
  devtool: isDevelopment ? 'inline-source-map' : false,
  performance: {
    hints: isDevelopment ? false : 'error',
    maxEntrypointSize: 60 * 1024,
    maxAssetSize: 60 * 1024,
  },
  stats: 'errors-warnings',
};
