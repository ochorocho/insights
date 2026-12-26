import { expect, test } from '@playwright/test';
import { openModule } from './support/backend.ts';

const DOCUMENT = '/content/insights?doc=Software/Markdown.md';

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
});
