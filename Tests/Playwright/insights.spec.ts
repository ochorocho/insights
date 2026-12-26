import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Frame, FrameLocator, Locator, Page } from '@playwright/test';
import { openModule } from './support/backend.ts';

/** The backend's notifications, in its top window. */
function notifications(page: Page): Locator {
  return page.locator('#alert-container');
}

/** The documents' navigation; on a phone it is folded and opened first. */
async function documents(frame: FrameLocator): Promise<Locator> {
  const menu = frame.locator('.boombox-insights__menu');
  if (!(await menu.evaluate((details: HTMLDetailsElement) => details.open))) {
    await menu.getByText('Documents', { exact: true }).click();
  }
  return frame.getByRole('navigation', { name: 'Documents' });
}

/**
 * The Insights module (EXT:insights): the documentation in the project's
 * Documentation/ folder. The Boombox project's documents are what it
 * asserts.
 */
test.describe('Insights', () => {
  // The first backend request after a cache flush rebuilds TYPO3's caches.
  test.describe.configure({ timeout: 90_000 });

  test('Insights lists every document and opens the README first', async ({ page }) => {
    const frame = await openModule(page, '/content/insights');

    await expect(frame.locator('h1')).toHaveText('Boombox documentation');
    const nav = await documents(frame);
    await expect(nav.getByRole('link', { name: 'Boombox documentation' })).toHaveAttribute('aria-current', 'page');
    for (const title of ['Wiring', 'Device setup', 'Prometheus metrics', 'Troubleshooting']) {
      await expect(nav.getByRole('link', { name: title, exact: true })).toBeVisible();
    }
  });

  test('Insights draws the diagrams and keeps links between documents inside', async ({ page }) => {
    const frame = await openModule(page, '/content/insights?doc=Hardware/Wiring.md');

    await expect(frame.locator('h1')).toHaveText('Wiring');
    await expect(frame.locator('.boombox-insights__diagram svg').first()).toBeVisible();
    await expect(frame.locator('pre > code.language-mermaid')).toHaveCount(0);

    await (await documents(frame)).getByRole('link', { name: 'Troubleshooting', exact: true }).click();
    await expect(frame.locator('h1')).toHaveText('Troubleshooting');
    await frame.locator('.boombox-insights__document').getByRole('link', { name: 'Prometheus metrics' }).click();

    await expect(frame.locator('h1')).toHaveText('Prometheus metrics');
    await expect(frame.locator('#troubleshooting')).toBeInViewport();
  });

  test('on a phone the documents fold away above the text', async ({ page, isMobile }) => {
    test.skip(!isMobile || (page.viewportSize()?.width ?? 0) > 767, 'one column only on a phone');
    const frame = await openModule(page, '/content/insights');

    await expect(frame.getByRole('navigation', { name: 'Documents' })).toBeHidden();
    await (await documents(frame)).getByRole('link', { name: 'Wiring', exact: true }).click();
    await expect(frame.locator('h1')).toHaveText('Wiring');
  });

  test('a diagram opens over the frame to zoom, fit and close', async ({ page }) => {
    const frame = await openModule(page, '/content/insights?doc=Hardware/Wiring.md');
    const diagram = frame.locator('.boombox-insights__diagram').first();

    await diagram.click();
    const dialog = frame.getByRole('dialog', { name: 'Diagram' });
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('svg')).toBeVisible();
    const level = dialog.getByLabel('Zoom level');
    const fitted = (await level.textContent()) as string;

    await dialog.getByRole('button', { name: 'Zoom in' }).click();
    await expect(level).not.toHaveText(fitted);
    await dialog.getByRole('button', { name: 'Fit' }).click();
    await expect(level).toHaveText(fitted);
    await dialog.locator('.boombox-diagram-viewer__stage').hover();
    await page.mouse.wheel(0, 300);
    await expect(level).not.toHaveText(fitted);

    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(diagram.locator('svg')).toBeVisible();
  });

  test('the last document is reached by scrolling the pages, not cut off below the window', async ({ page, isMobile }) => {
    test.skip(isMobile && (page.viewportSize()?.width ?? 0) <= 767, 'a phone folds the pages away above the text');
    await page.setViewportSize({ width: (page.viewportSize() as { width: number }).width, height: 600 });
    const frame = await openModule(page, '/content/insights');
    const nav = await documents(frame);
    const last = nav.getByRole('link').last();

    await last.scrollIntoViewIfNeeded();
    const bottom = await last.evaluate((link) => link.getBoundingClientRect().bottom - window.innerHeight);
    expect(bottom).toBeLessThanOrEqual(0);
  });

  test('the current document scrolls under the search, not over it', async ({ page, isMobile }) => {
    test.skip(isMobile && (page.viewportSize()?.width ?? 0) <= 767, 'a phone folds the pages away above the text');
    await page.setViewportSize({ width: (page.viewportSize() as { width: number }).width, height: 600 });
    const frame = await openModule(page, '/content/insights');
    const search = frame.getByRole('searchbox', { name: 'Search the documentation' });
    const current = (await documents(frame)).locator('[aria-current="page"]');

    // Scroll the menu until the current document sits behind the search.
    const onTop = await current.evaluate((link) => {
      const menu = link.closest('.boombox-insights__menu') as HTMLElement;
      const input = (menu.querySelector('input[type="search"]') as HTMLInputElement).getBoundingClientRect();
      menu.scrollTop += link.getBoundingClientRect().top - input.top;
      const box = link.getBoundingClientRect();
      return document.elementFromPoint(box.left + 8, input.top + input.height / 2)?.closest('.boombox-insights__search') !== null;
    });
    expect(onTop).toBe(true);
    await expect(search).toBeVisible();
  });

  test('the pages hide from the top bar, and stay hidden on the next page', async ({ page, isMobile }) => {
    test.skip(isMobile, 'a phone folds the pages away already');
    const frame = await openModule(page, '/content/insights?doc=Hardware/Wiring.md');
    const toggle = frame.getByRole('button', { name: 'Hide pages' });
    const pages = frame.getByRole('navigation', { name: 'Documents' });

    await toggle.click();
    await expect(pages).toBeHidden();
    await expect(frame.getByRole('button', { name: 'Show pages' })).toHaveAttribute('aria-expanded', 'false');

    await page.goto('/typo3/module/content/insights?doc=README.md');
    await expect(frame.locator('h1')).toHaveText('Boombox documentation');
    await expect(pages).toBeHidden();

    await frame.getByRole('button', { name: 'Show pages' }).click();
    await expect(pages).toBeVisible();
  });

  test('the documentation is searched as you type, and a hit opens its section', async ({ page }) => {
    const frame = await openModule(page, '/content/insights');
    await documents(frame);
    const field = frame.getByRole('searchbox', { name: 'Search the documentation' });
    const results = frame.locator('[data-docs-list]');

    await field.fill('node_exporter 9100');
    const hit = results.getByRole('link').filter({ hasText: 'Prometheus metrics ›' }).first();
    await expect(hit).toBeVisible();
    await expect(hit.locator('mark').first()).toBeVisible();
    await expect(frame.getByRole('navigation', { name: 'Documents' })).toBeHidden();
    // The hits stay in their column, long commands in them too.
    await field.fill('BOOMBOX_AMP_GPIO');
    await expect(results.getByRole('link').first()).toBeVisible();
    const edges = await frame.locator('.boombox-insights').evaluate((layout) => ({
      results: (layout.querySelector('[data-docs-results]') as HTMLElement).getBoundingClientRect().right,
      text: (layout.querySelector('.boombox-insights__document') as HTMLElement).getBoundingClientRect().left,
      single: getComputedStyle(layout).gridTemplateColumns.split(' ').length === 1,
    }));
    if (!edges.single) {
      expect(edges.results).toBeLessThanOrEqual(edges.text);
    }
    await field.fill('node_exporter 9100');

    await hit.click();
    await expect(frame.locator('h1')).toHaveText('Prometheus metrics');
    expect(new URL((page.frames().find((candidate) => candidate.name() === 'list_frame') as Frame).url()).hash).not.toBe('');

    await documents(frame);
    await field.fill('zzzqqq');
    await expect(frame.getByText('Nothing found.')).toBeVisible();
    await field.fill('');
    await expect(frame.getByRole('navigation', { name: 'Documents' })).toBeVisible();

    // Enter opens the first hit.
    await field.fill('Bill of materials');
    await expect(results.getByRole('link').first()).toBeVisible();
    await field.press('Enter');
    await expect(frame.locator('h1')).toHaveText('Bill of materials');
  });

  test('an example block is copied with its Copy button', async ({ page, context, baseURL }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: new URL(baseURL as string).origin });
    const frame = await openModule(page, '/content/insights?doc=Software/DeviceSetup.md');
    const example = frame.locator('.boombox-insights__example').first();
    const copy = example.getByRole('button', { name: 'Copy the example' });

    await example.hover();
    await copy.click();

    await expect(copy).toContainText('Copied');
    await expect(notifications(page).getByText('Copied to clipboard')).toBeVisible();
    const expected = ((await example.locator('code').textContent()) as string).replace(/\n$/, '');
    const copied = await (page.frames().find((candidate) => candidate.name() === 'list_frame') as Frame).evaluate(() => navigator.clipboard.readText());
    expect(copied).toBe(expected);
    // The diagrams get no button.
    await expect(frame.locator('.boombox-insights__diagram .boombox-insights__copy')).toHaveCount(0);
  });

  test('a file a document links is downloaded, not opened', async ({ page }) => {
    const frame = await openModule(page, '/content/insights?doc=Software/Metrics.md');
    const downloading = page.waitForEvent('download');

    await frame.locator('.boombox-insights__document').getByRole('link', { name: 'boombox-grafana-dashboard.json' }).click();

    const download = await downloading;
    expect(download.suggestedFilename()).toBe('boombox-grafana-dashboard.json');
    expect(JSON.parse(readFileSync(await download.path(), 'utf8'))).toMatchObject({ uid: 'boombox-speakers' });
  });

  test('Insights hands out no file outside the documentation', async ({ page }) => {
    const frame = await openModule(page, '/content/insights?doc=Software/Metrics.md');
    const href = await frame.locator('.boombox-insights__document').getByRole('link', { name: 'boombox-grafana-dashboard.json' }).getAttribute('href');

    expect((await page.request.get((href as string).replace(/download=[^&]+/, 'download=..%2Fcomposer.json'))).status()).toBe(404);
  });

  test('a download needs a document that links it', async ({ page }) => {
    const frame = await openModule(page, '/content/insights?doc=Software/Metrics.md');
    const href = (await frame.locator('.boombox-insights__document').getByRole('link', { name: 'boombox-grafana-dashboard.json' }).getAttribute('href')) as string;

    const linked = await page.request.get(href);
    expect(linked.status()).toBe(200);
    expect(linked.headers()['content-disposition']).toBe("attachment; filename*=UTF-8''boombox-grafana-dashboard.json");
    expect((await page.request.get(href.replace(/doc=[^&]+/, 'doc=README.md'))).status()).toBe(404);
    expect((await page.request.get(href.replace(/doc=[^&]+&?/, ''))).status()).toBe(404);
    expect((await page.request.get(href.replace(/download=[^&]+/, 'download=a%00.json'))).status()).toBe(404);
  });

  test('Insights refuses a path outside the documentation', async ({ page }) => {
    const frame = await openModule(page, '/content/insights?doc=../composer.json');

    await expect(frame.locator('h1')).toHaveText('Boombox documentation');
  });
});
