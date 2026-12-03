import { defineConfig, devices } from '@playwright/test';

// Browser smoke tests against a running Sulu project with the bundle installed (FW-967, docs/developer/testing.md).
export default defineConfig({
  testDir: '.',
  testMatch: '*.spec.mjs',
  // Both specs write to the same database.
  workers: 1,
  timeout: 60_000,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: process.env.FW_BROWSER_BASE_URL ?? 'http://127.0.0.1:8000',
    locale: 'en-US',
    trace: 'retain-on-failure',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
