import { expect, test } from '../fixtures/auth.fixture';

test.describe('Password protected share', { tag: '@anonymous' }, () => {
  const password = 'SharePass123!';

  test('reroutes a protected image to the locked page and unlocks with the correct password', async ({
    page,
    sharePage,
    api,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const share = await api.shares.createImageShare(imageId);
    await api.shares.setSharePassword(share.shareId, password);
    await api.shares.publishShare(share.shareId);

    await expect
      .poll(
        async () => {
          const response = await page.request.get(`/api/image/${imageId}.png`);
          return response.status();
        },
        { timeout: 15000 },
      )
      .toBe(423);

    await page.goto(`/image/${imageId}.png`);
    await expect(sharePage.protectedHeading).toBeVisible();

    await sharePage.unlock('WrongPassword1!');
    const toast = await sharePage.waitForToast();
    await expect(toast).toContainText('Incorrect password');
    await expect(sharePage.protectedHeading).toBeVisible();

    await sharePage.unlock(password);
    await expect(sharePage.protectedHeading).toBeHidden();

    await expect
      .poll(async () => {
        const response = await page.request.get(`/api/image/${imageId}.png`);
        return response.status();
      })
      .toBe(200);
  });
  for (const valid of [true, false]) {
    const result = valid ? 'successful' : 'failed';
    test(`ignores a late ${result} unlock after leaving the locked share`, async ({
      hold,
      page,
      sharePage,
      api,
    }) => {
      const imageId = await api.content.uploadImage({ isPublic: false });
      const { shareId } = await api.shares.createImageShare(imageId);
      await api.shares.setSharePassword(shareId, password);
      await api.shares.publishShare(shareId);
      const endpoint = `**/api/share/${shareId}/unlock`;
      const unlock = await hold(endpoint, 'POST', { fetched: true });

      await sharePage.gotoLocked(shareId);
      await sharePage.unlock(valid ? password : 'WrongPassword1!');
      await unlock.started;

      const origin = await page.evaluate(() => performance.timeOrigin);
      await page.locator('header a[href="/profile/login"]').click();
      await expect(
        page.getByRole('heading', { name: 'Welcome back' }),
      ).toBeVisible();
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);

      const completed = page.waitForResponse(endpoint);
      unlock.release();
      await (await completed).finished();
      await page.evaluate(
        () =>
          new Promise<void>((resolve) =>
            requestAnimationFrame(() => resolve()),
          ),
      );
      await expect(page).toHaveURL(/\/profile\/login/);
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
      await expect(page.locator('[data-sonner-toast]')).toHaveCount(0);
    });
  }
});
