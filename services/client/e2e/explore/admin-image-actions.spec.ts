import { expect, test } from '../fixtures/auth.fixture';

test.describe('Explore admin image actions', () => {
  test('a failed admin visibility change cannot notify a page after its image action detaches', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const image = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await expect(explorePage.cardFor(image)).toBeVisible();
    await explorePage.switchViewMode('List');
    const release = Promise.withResolvers<void>();
    const started = Promise.withResolvers<void>();
    await page.route(`**/api/admin/image/${image}`, async (route) => {
      if (route.request().method() !== 'PATCH') return route.fallback();
      started.resolve();
      await release.promise;
      await route.fulfill({
        status: 503,
        json: { message: 'Temporary visibility failure' },
      });
    });
    try {
      const action = page.getByRole('menuitem', { name: 'Make Private' });
      await explorePage.clickUntil(
        explorePage.rowFor(image).getByLabel('Image actions'),
        action,
      );
      await action.click();
      await started.promise;
      await page.keyboard.press('Escape');
      await page.getByRole('link', { name: 'History', exact: true }).click();
      await expect(page).toHaveURL(/\/history$/);
      const failed = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === `/api/admin/image/${image}` &&
          response.status() === 503,
      );
      release.resolve();
      await (await failed).finished();
      await page.evaluate(() => new Promise<number>(requestAnimationFrame));
      expect(
        await page
          .locator(
            '[data-sonner-toast][data-type="error"]:not([data-removed="true"])',
          )
          .count(),
      ).toBe(0);
    } finally {
      release.resolve();
    }
  });

  test('an admin can retry deleting an image from the same confirmation', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const [image, sibling] = await Promise.all([
      owner.content.uploadImage({ isPublic: true }),
      owner.content.uploadImage({ isPublic: true }),
    ]);
    const { displayName } = (await owner.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await expect(explorePage.cardFor(image)).toBeVisible();
    await explorePage.switchViewMode('List');
    const row = explorePage.rowFor(image);
    const remove = page.getByRole('menuitem', { name: 'Delete', exact: true });
    await explorePage.clickUntil(row.getByLabel('Image actions'), remove);
    await remove.click();
    const confirm = page.getByRole('button', {
      name: 'Delete Image',
      exact: true,
    });

    const endpoint = `**/api/admin/image/${image}`;
    await page.route(
      endpoint,
      (route) =>
        route.fulfill({
          status: 503,
          json: { message: 'Temporary deletion failure' },
        }),
      { times: 1 },
    );
    const failed = page.waitForResponse(endpoint);
    await confirm.click();
    expect((await failed).status()).toBe(503);
    await expect(row).toBeVisible();
    expect((await owner.content.getImage(image)).status).toBe(200);
    await expect(confirm).toBeEnabled();

    const retry = page.waitForResponse(endpoint);
    await confirm.click();
    expect((await retry).ok()).toBe(true);
    await expect(row).toBeHidden();
    await expect(confirm).toBeHidden();
    expect(await owner.content.listHistoryIds()).not.toContain(image);

    const remaining = explorePage.rowFor(sibling);
    await explorePage.clickUntil(remaining.getByLabel('Image actions'), remove);
    await expect(confirm).toBeHidden();
  });

  test('an admin makes another user image private', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: false });
    await owner.content.setMediaVisibility([imageId], true);
    const { displayName } = (await owner.users.getMe()).data;

    await page.goto(`/explore?search=${displayName}&searchBy=user`);
    await expect(explorePage.cardFor(imageId)).toBeVisible();
    await explorePage.switchViewMode('List');

    const row = explorePage.rowFor(imageId);
    const makePrivate = page.getByRole('menuitem', { name: 'Make Private' });
    await explorePage.clickUntil(row.getByLabel('Image actions'), makePrivate);

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/admin/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );
    await makePrivate.click();

    const response = await patchResponse;
    expect(response.ok()).toBe(true);

    const { data } = await owner.content.getImage(imageId);
    expect(data).toMatchObject({ data: { isPublic: false } });
  });
});
