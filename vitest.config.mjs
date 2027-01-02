import { defineConfig } from 'vitest/config';

export default defineConfig({
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.ts', 'site/*.test.mjs'],
    restoreMocks: true,
    unstubGlobals: true,
  },
});
