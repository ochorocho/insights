import { expect, test } from '@playwright/test';
import { openModule } from './support/backend.ts';

const DOCUMENT = '/content/insights?doc=Software/Markdown.md';
const VITEPRESS = '/content/insights?doc=Software/VitePress.md';

/** What GitHub and GitLab add to Markdown, with this extension's own sample document. */
test.describe('Markdown features', () => {
  test.describe.configure({ timeout: 90_000 });

  test('an image beside the document is shown', async ({ page }) => {
    const frame = await openModule(page, DOCUMENT);
    const image = frame.getByRole('img', { name: 'Front of the speaker' });

    await expect(image).toBeVisible();
    await expect.poll(() => image.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(240);
  });

  test('a script in an SVG does not run, even opened on its own', async ({ page }) => {
    const frame = await openModule(page, DOCUMENT);
    await frame.locator('.boombox-insights__document').getByRole('link', { name: 'drawing' }).click();

    // The drawing itself, not a page around it.
    await expect(frame.locator(':root > circle').first()).toBeVisible();
    await expect(frame.locator(':root')).not.toHaveAttribute('data-ran');
  });

  test('an image needs a document that shows it', async ({ page }) => {
    const frame = await openModule(page, DOCUMENT);
    const src = (await frame.getByRole('img', { name: 'Front of the speaker' }).getAttribute('src')) as string;

    const shown = await page.request.get(src);
    expect(shown.status()).toBe(200);
    expect(shown.headers()['content-type']).toBe('image/svg+xml');
    expect(shown.headers()['content-security-policy']).toContain('sandbox');
    expect((await page.request.get(src.replace(/doc=[^&]+/, 'doc=README.md'))).status()).toBe(404);
    expect((await page.request.get(src.replace(/image=[^&]+/, 'image=..%2Fcomposer.json'))).status()).toBe(404);
  });

  test('alerts, footnotes and front matter are rendered', async ({ page }) => {
    const frame = await openModule(page, DOCUMENT);
    const article = frame.locator('.boombox-insights__document');

    await expect(article.locator('.callout-title')).toHaveText(['Note', 'Tip', 'Important', 'Hot iron', 'Caution']);
    await expect(article).not.toContainText('status: sample');
    await article.locator('.footnote-ref').click();
    await expect(article.locator('.footnotes')).toBeInViewport();
    await article.locator('.footnote-backref').click();
    await expect(article.locator('.footnote-ref')).toBeInViewport();
  });

  test('a link in the text looks like one', async ({ page }) => {
    const frame = await openModule(page, DOCUMENT);
    const article = frame.locator('.boombox-insights__document');

    await expect(article.getByRole('link', { name: 'drawing' })).toHaveCSS('text-decoration-line', 'underline');
    await expect(article.locator('.heading-permalink').first()).toHaveCSS('text-decoration-line', 'none');
  });

  test('code is coloured by its language, its text unchanged', async ({ page }) => {
    const frame = await openModule(page, DOCUMENT);
    const code = (language: string) => frame.locator(`code.language-${language}`);

    await expect(code('bash').locator('.tok-comment')).toHaveText('# Install <b>it</b>');
    await expect(code('bash').locator('.tok-string').first()).toHaveText('"/opt"');
    await expect(code('yaml').locator('.tok-comment')).toHaveText('# the speaker');
    await expect(code('json').locator('.tok-bool')).toHaveText('true');
    await expect(code('php').locator('.tok-string')).toHaveText("'boombox'");
    await expect(code('html').locator('.tok-typeName').first()).toHaveText('a');
    await expect(code('typoscript').locator('[class^="tok-"]').first()).toBeVisible();
    await expect(code('unknown').locator('span')).toHaveCount(0);
    expect(await code('bash').textContent()).toBe('# Install <b>it</b>\nexport TARGET="/opt"\nsudo apt install -y "$TARGET"\n');
  });

  test('VitePress containers are callouts and folds, a code group its blocks', async ({ page }) => {
    const frame = await openModule(page, VITEPRESS);
    const article = frame.locator('.boombox-insights__document');

    await expect(article.locator('.callout-title')).toHaveText(['Tip', 'Mind the volume', 'Danger']);
    await expect(article.locator('details[open] > summary')).toHaveText('Pins');
    await expect(article.getByText('Pin 12 is SCLK.')).toBeVisible();
    await expect(article.locator('code.language-sh [class^="tok-"]').first()).toBeVisible();
    await expect(article.locator('code.language-ts [class^="tok-"]').first()).toBeVisible();
    await expect(article).not.toContainText(':::');
    await expect(article).not.toContainText('[[toc]]');
  });

  test('VitePress links from the root reach public/ and the documents', async ({ page }) => {
    const frame = await openModule(page, VITEPRESS);
    const image = frame.getByRole('img', { name: 'Wiring overview' });

    await expect(image).toBeVisible();
    await expect.poll(() => image.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(200);
    await frame.locator('.boombox-insights__document').getByRole('link', { name: 'wiring' }).click();
    await expect(frame.locator('h1')).toHaveText('Wiring');
  });

  test('a video plays, in parts, and only on a click', async ({ page }) => {
    const frame = await openModule(page, VITEPRESS);
    const video = frame.locator('video[aria-label="Test pattern"]');

    await expect(video).toBeVisible();
    expect(await video.evaluate((player: HTMLVideoElement) => [player.paused, player.preload])).toEqual([true, 'none']);
    await video.evaluate((player: HTMLVideoElement) => {
      player.muted = true;
      return player.play();
    });
    await expect.poll(() => video.evaluate((player: HTMLVideoElement) => player.currentTime)).toBeGreaterThan(0);
    expect(await video.evaluate((player: HTMLVideoElement) => player.videoWidth)).toBe(320);
    await expect(frame.getByText('The video "Never recorded" is not available.')).toBeVisible();

    const src = (await video.getAttribute('src')) as string;
    const part = await page.request.get(src, { headers: { Range: 'bytes=0-1' } });
    expect(part.status()).toBe(206);
    expect(part.headers()['content-range']).toMatch(/^bytes 0-1\/\d+$/);
    expect((await part.body()).length).toBe(2);
    expect((await page.request.get(src.replace(/doc=[^&]+/, 'doc=README.md'))).status()).toBe(404);
  });

  test('a document in node_modules is neither listed, found nor opened', async ({ page }) => {
    const frame = await openModule(page, VITEPRESS);
    const menu = frame.locator('.boombox-insights__menu');
    // On a phone the documents and the search are folded away.
    if (!(await menu.evaluate((details: HTMLDetailsElement) => details.open))) {
      await menu.getByText('Documents', { exact: true }).click();
    }

    await expect(frame.getByRole('navigation', { name: 'Documents' })).not.toContainText('A dependency');
    await frame.getByRole('searchbox', { name: 'Search the documentation' }).fill('left-pad');
    await expect(frame.getByText('Nothing found.')).toBeVisible();

    const opened = await openModule(page, '/content/insights?doc=node_modules/left-pad/README.md');
    await expect(opened.locator('h1')).toHaveText('Boombox documentation');
  });

  test('a module links the document that names it, at its section', async ({ page }) => {
    const frame = await openModule(page, '/user/setup');
    // The core gives a link in the DocHeader the role of a button.
    await frame.getByRole('button', { name: 'Documentation', exact: true }).click();

    await expect(frame.locator('h1')).toHaveText('Using the speaker');
    await expect(page).toHaveURL(/insights/);
    expect(await frame.locator('h1').evaluate(() => location.hash)).toBe('#pairing');
  });

  test('a module several documents name lists them', async ({ page }) => {
    const frame = await openModule(page, '/site/configuration');
    await frame.getByRole('button', { name: 'Documentation', exact: true }).click();
    await expect(frame.getByRole('link', { name: 'Using the speaker', exact: true })).toBeVisible();
    await frame.getByRole('link', { name: 'Configuration', exact: true }).click();

    await expect(frame.locator('h1')).toHaveText('Configuration');
  });

  test('a module no document names has no link', async ({ page }) => {
    const frame = await openModule(page, '/content/insights');

    await expect(frame.getByRole('button', { name: 'Reload' })).toBeVisible();
    await expect(frame.getByRole('button', { name: 'Documentation', exact: true })).toHaveCount(0);
  });
});
