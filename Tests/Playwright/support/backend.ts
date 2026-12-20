/**
 * Signing in to the TYPO3 backend and opening a module, for this
 * extension's specs. Kept here rather than imported from the project, so
 * the extension's tests travel with it.
 *
 * The account comes from TYPO3_BACKEND_USER and TYPO3_BACKEND_PASSWORD;
 * without them, the Boombox project's seeded admin.
 */
import type { FrameLocator, Page } from '@playwright/test';

export const ADMIN = {
  username: process.env.TYPO3_BACKEND_USER ?? 'admin',
  password: process.env.TYPO3_BACKEND_PASSWORD ?? 'Password.1',
};

/** Signs in, unless the browser context already has a session, and waits for the backend shell. */
export async function login(page: Page, account: { username: string; password: string } = ADMIN): Promise<void> {
  await page.goto('/typo3/');
  if (await page.locator('typo3-backend-module-router').count()) {
    return;
  }
  await page.locator('#t3-username').fill(account.username);
  await page.locator('#t3-password').fill(account.password);
  await page.locator('.t3js-login-submit').click();
  await page.locator('typo3-backend-module-router').waitFor();
}

/**
 * Opens a backend module by its route path and returns the frame it renders
 * in: the backend shell hosts modules in an iframe. Ready once the module's
 * own heading is painted, not the module shown before.
 */
export async function openModule(page: Page, route: string): Promise<FrameLocator> {
  await login(page);
  await page.goto(`/typo3/module${route}`);
  const frame = page.frameLocator('iframe[name="list_frame"]');
  await frame.locator('h1').first().waitFor();
  return frame;
}
