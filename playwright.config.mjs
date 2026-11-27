import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: 'tests/browser',
  outputDir: 'test-results',
  use: { baseURL: process.env.QR_BASE_URL ?? 'http://127.0.0.1:8876' },
  reporter: 'list'
});
