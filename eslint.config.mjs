import eslint from '@eslint/js';
import { defineConfig } from 'eslint/config';
import typescript from 'typescript-eslint';

export default defineConfig(
  { ignores: ['assets/', 'build/', 'vendor/'] },
  eslint.configs.recommended,
  {
    files: ['src/**/*.ts'],
    extends: [typescript.configs.strictTypeChecked, typescript.configs.stylisticTypeChecked],
    languageOptions: { parserOptions: { projectService: true } },
    rules: {
      // The page always contains the elements that the scripts look for.
      '@typescript-eslint/no-non-null-assertion': 'off',
      '@typescript-eslint/no-unnecessary-type-parameters': 'off',
      // Does not see what other functions change while one waits.
      '@typescript-eslint/no-unnecessary-condition': 'off',
      '@typescript-eslint/no-confusing-void-expression': ['error', { ignoreArrowShorthand: true }],
      '@typescript-eslint/restrict-template-expressions': ['error', { allowNumber: true }],
    },
  },
  {
    files: ['scripts/*.js', 'tests/**/*.js'],
    languageOptions: { sourceType: 'commonjs', globals: Object.fromEntries(['require', 'module', 'process', 'console', '__dirname', 'Buffer', 'URL', 'setTimeout', 'clearTimeout', 'performance', 'window', 'document', 'location', 'getComputedStyle', 'fetch', 'NodeFilter', 'navigator'].map(name => [name, 'readonly'])) },
  },
  {
    files: ['site/*.mjs'],
    languageOptions: { globals: Object.fromEntries(['process', 'console', 'URL', 'Request', 'Response', 'fetch'].map(name => [name, 'readonly'])) },
  }
);
