import { defineConfig, devices } from '@playwright/test';

/** Runs inside DDEV: ddev playwright test */
export default defineConfig({
  testDir: 'Tests/Playwright',
  fullyParallel: false,
  workers: 1,
  reporter: [
    ['list'],
    ['html', { open: 'never' }],
    ['junit', { outputFile: 'test-results/junit.xml' }],
  ],
  use: {
    // The web container itself: CI may name the project differently. HTTPS, for
    // the clipboard; its certificate is unknown to the browser.
    baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'https://web',
    ignoreHTTPSErrors: true,
    // As DDEV's router sends it: PHP takes a request for HTTPS by this header.
    extraHTTPHeaders: { 'X-Forwarded-Proto': 'https' },
    locale: 'en-GB',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    {
      name: 'desktop',
      use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 800 } },
    },
    {
      name: 'tablet',
      use: { ...devices['Desktop Chrome'], viewport: { width: 820, height: 1180 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
    },
    {
      name: 'phone',
      use: { ...devices['Pixel 7'] },
    },
  ],
});
