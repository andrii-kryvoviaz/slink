import { expect, test } from '@e2e/fixtures/auth.fixture';
import { live } from '@e2e/helpers/ssr';
import type { Page } from '@playwright/test';

const manifest = '**/_app/version.json';

const origin = (page: Page) => page.evaluate(() => performance.timeOrigin);

async function navigate(page: Page, name: string, path: string) {
  await page.getByRole('link', { name, exact: true }).first().click();
  await page.waitForURL(`**${path}`);
  await live(page);
}

test.describe('New version', { tag: '@sc-1226' }, () => {
  test('a detected version turns the next navigation into a full page load', async ({
    page,
  }) => {
    await page.goto('/explore');
    await live(page);

    const started = await origin(page);
    await navigate(page, 'History', '/history');
    expect(await origin(page)).toBe(started);

    await page.route(manifest, (route) =>
      route.fulfill({ json: { version: 'another-build' } }),
    );
    const checked = page.waitForResponse(manifest);
    await page.evaluate(() => window.dispatchEvent(new Event('focus')));
    await (await checked).finished();
    await page.evaluate(
      () =>
        new Promise<void>((resolve) => requestAnimationFrame(() => resolve())),
    );

    await navigate(page, 'Explore', '/explore');
    await expect.poll(() => origin(page)).not.toBe(started);
  });
});
