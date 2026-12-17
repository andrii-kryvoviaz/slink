import { expect, test } from '@e2e/fixtures/auth.fixture';

test('a failed collection item removal can be retried from the same confirmation', async ({
  api,
  page,
}) => {
  const [collection, image] = await Promise.all([
    api.content.createCollection({ name: `Retry ${crypto.randomUUID()}` }),
    api.content.uploadImage(),
  ]);
  await api.content.addImageToCollection(collection, image);
  await page.goto(`/collection/${collection}`);
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  const card = page.locator('[data-slot="media-card"]');
  await card
    .getByRole('button', { name: 'Collection item actions', exact: true })
    .click();
  await page
    .getByRole('menuitem', { name: 'Remove from Collection', exact: true })
    .click();
  const confirm = page.getByRole('button', { name: 'Remove', exact: true });

  const endpoint = `**/api/collection/${collection}/items/${image}`;
  await page.route(
    endpoint,
    (route) =>
      route.fulfill({
        status: 503,
        json: { message: 'Temporary removal failure' },
      }),
    { times: 1 },
  );
  const failed = page.waitForResponse(endpoint);
  await confirm.click();
  expect((await failed).status()).toBe(503);
  await expect(card).toBeVisible();
  await expect(confirm).toBeEnabled();

  const retry = page.waitForResponse(endpoint);
  await confirm.click();
  expect((await retry).ok()).toBe(true);
  await expect(confirm).toBeHidden();
  await expect(card).toBeHidden();
  expect(await api.content.getCollectionItems(collection)).toEqual([]);
  expect((await api.content.getImage(image)).status).toBe(200);
});

test('a collection item removal succeeds when the follow-up image read fails', async ({
  api,
  page,
}) => {
  const [collection, image] = await Promise.all([
    api.content.createCollection({ name: `Detail ${crypto.randomUUID()}` }),
    api.content.uploadImage(),
  ]);
  await api.content.addImageToCollection(collection, image);
  await page.route(`**/api/image/${image}/detail`, (route) =>
    route.fulfill({ status: 500, json: { message: 'Temporary read failure' } }),
  );
  await page.goto(`/collection/${collection}`);
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  const card = page.locator('[data-slot="media-card"]');
  await card
    .getByRole('button', { name: 'Collection item actions', exact: true })
    .click();
  await page
    .getByRole('menuitem', { name: 'Remove from Collection', exact: true })
    .click();

  const removal = page.waitForResponse(
    `**/api/collection/${collection}/items/${image}`,
  );
  await page.getByRole('button', { name: 'Remove', exact: true }).click();
  expect((await removal).ok()).toBe(true);
  await expect(card).toBeHidden();
  await expect(
    page.locator('[data-sonner-toast]:not([data-removed="true"])'),
  ).toHaveCount(0);
  expect(await api.content.getCollectionItems(collection)).toEqual([]);
});

for (const outcome of ['success', 'failure'] as const) {
  test(`a late collection edit ${outcome} cannot notify a reopened editor for the same collection`, async ({
    api,
    page,
    collectionsPage,
  }) => {
    const id = await api.content.createCollection({
      name: `Original ${crypto.randomUUID()}`,
    });
    await collectionsPage.goto();
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    await collectionsPage.setViewMode('table');
    await collectionsPage.openEditDialog(id);
    const release = Promise.withResolvers<void>();
    const started = Promise.withResolvers<void>();
    await page.route(
      '**/api/collection',
      async (route) => {
        if (route.request().method() !== 'PATCH') return route.fallback();
        started.resolve();
        await release.promise;
        if (outcome === 'failure') {
          await route.fulfill({
            status: 503,
            json: { message: 'Temporary collection failure' },
          });
        } else {
          await route.continue();
        }
      },
      { times: 1 },
    );
    try {
      await collectionsPage.editNameInput.fill(`Submitted ${id}`);
      await collectionsPage.editNameInput.press('Enter');
      await started.promise;
      await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Close', exact: true })
        .click();
      await expect(page.getByRole('dialog')).toBeHidden();
      await collectionsPage.openEditDialog(id);
      const draft = `New draft ${id}`;
      await collectionsPage.editNameInput.fill(draft);
      const completed = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === '/api/collection' &&
          response.request().method() === 'PATCH',
      );
      release.resolve();
      await (await completed).finished();
      await page.evaluate(() => new Promise<number>(requestAnimationFrame));
      await expect(page.getByRole('dialog')).toBeVisible();
      await expect(collectionsPage.editNameInput).toHaveValue(draft);
      expect(
        await page
          .locator('[data-sonner-toast]:not([data-removed="true"])')
          .count(),
      ).toBe(0);
    } finally {
      release.resolve();
    }
  });
}
