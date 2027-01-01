import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { lose } from '@e2e/helpers/poster';
import { provisionUser } from '@e2e/helpers/provisioning';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import { HistoryPage } from '@e2e/pages/HistoryPage';
import { LayoutControls } from '@e2e/pages/LayoutControls';
import type { Locator } from '@playwright/test';

const video = 'sample.webm';

async function clashes(scope: Locator, target: Locator) {
  return target.evaluate(
    (target, scope) => {
      const box = target.getBoundingClientRect();
      const drawn = (node: Element) =>
        node.matches('svg') ||
        [...node.childNodes].some(
          (child) =>
            child.nodeType === Node.TEXT_NODE && child.textContent?.trim(),
        );

      return [...scope!.querySelectorAll('*')]
        .filter((node) => !target.contains(node) && !node.contains(target))
        .filter(drawn)
        .filter((node) =>
          node.checkVisibility({
            opacityProperty: true,
            visibilityProperty: true,
          }),
        )
        .filter((node) => {
          const other = node.getBoundingClientRect();
          return (
            Math.min(box.right, other.right) - Math.max(box.left, other.left) >
              1 &&
            Math.min(box.bottom, other.bottom) - Math.max(box.top, other.top) >
              1
          );
        })
        .map((node) => node.textContent?.trim() || node.outerHTML.slice(0, 80));
    },
    await scope.elementHandle(),
  );
}

test.describe('Video tile overlay', { tag: ['@serial', '@sc-1689'] }, () => {
  test('keeps the duration clear of the license', async ({
    signIn,
    settingsApi,
  }) => {
    await settingsApi.set('media', { enableLicensing: true });
    const account = unique('overlay');
    const user = await provisionUser(account);
    const id = await user.content.uploadVideo(video, { isPublic: true });
    const { displayName } = (await user.users.getMe()).data;
    const page = await signIn(account);
    const layoutControls = new LayoutControls(page);

    await layoutControls.setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await page.goto(`${ExplorePage.URL}?search=${displayName}&searchBy=user`);

    const card = new ExplorePage(page).cardFor(id);
    const license = card.getByText('All Rights Reserved').first();
    await expect(license).toBeVisible();
    await page.mouse.move(0, 0);
    await expect
      .poll(() => clashes(card, card.getByText('1:15', { exact: true })))
      .toEqual([]);
  });

  test('leaves the failed poster notice readable and lists the duration', async ({
    signIn,
  }) => {
    const account = unique('notice');
    const user = await provisionUser(account);
    const id = await user.content.uploadVideo(video);
    const page = await signIn(account);
    await lose(page, id);
    const history = new HistoryPage(page);
    const layout = new LayoutControls(page);
    const card = history.cardFor(id);
    const mark = card.getByRole('img', { name: 'Video' });

    for (const viewMode of ['grid', 'list'] as const) {
      await test.step(viewMode, async () => {
        await layout.setSettingCookie('history', JSON.stringify({ viewMode }));
        await history.goto();
        await expect(card.getByText('Media unavailable')).toBeAttached();
        await page.mouse.move(0, 0);
        await expect.poll(() => clashes(card, mark)).toEqual([]);
      });
    }

    await expect(card.getByText('1:15', { exact: true })).toHaveCount(2);
  });
});
