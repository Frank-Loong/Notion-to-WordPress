// Browsers are listed under "browserslist" in package.json.
module.exports = api => ({
  presets: [
    ['@babel/preset-env', api.env('test') ? { targets: { node: 'current' } } : {}],
    '@babel/preset-typescript',
  ],
});
