import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniquePng } from '@e2e/helpers/uniqueImage';

test('creating a collection finishes assigning uploaded images after leaving the page', async ({
  page,
  uploadPage,
  api,
}) => {
  await uploadPage.goto();
  const before = new Set(await api.content.listHistoryIds());
  await uploadPage.uploadMultipleImages(2);
  await expect(page.getByRole('heading', { name: 'Complete' })).toBeVisible();
  const ids = (await api.content.listHistoryIds()).filter(
    (id) => !before.has(id),
  );
  expect(ids).toHaveLength(2);
  const release = Promise.withResolvers<void>();
  const created = Promise.withResolvers<string>();
  await page.route(/\/api\/collection$/, async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    const response = await route.fetch();
    expect(response.ok()).toBe(true);
    const payload: { id?: string; data?: { id?: string } } =
      await response.json();
    const id = payload.id ?? payload.data?.id;
    if (!id) throw new Error('Expected created collection ID');
    created.resolve(id);
    await release.promise;
    await route.fulfill({ response });
  });

  try {
    await uploadPage.collectionNameInput.fill(
      `Upload collection ${crypto.randomUUID()}`,
    );
    await uploadPage.createCollectionButton.click();
    const id = await created.promise;
    await page.getByRole('link', { name: 'History', exact: true }).click();
    await expect(page).toHaveURL(/\/history$/);
    release.resolve();
    await expect
      .poll(async () =>
        (await api.content.getCollectionItems(id))
          .map((item) => item.itemId)
          .sort(),
      )
      .toEqual(ids.sort());
    await expect(page).toHaveURL(/\/history$/);
    await expect(
      page.getByRole('heading', { name: 'Upload History', exact: true }),
    ).toBeVisible();
  } finally {
    release.resolve();
  }
});

test('retry waits for collection creation and assigns every completed upload to that collection', async ({
  page,
  uploadPage,
  api,
}) => {
  const before = new Set(await api.content.listHistoryIds());
  const collections = new Set(
    (await api.content.listCollections()).map((collection) => collection.id),
  );
  await page.route(
    /\/api\/upload\/chunked\/[^/]+\/\d+/,
    async (route) => {
      if (route.request().method() !== 'PUT') return route.fallback();
      await route.fulfill({
        status: 503,
        json: { error: { message: 'Please retry this upload.' } },
      });
    },
    { times: 1 },
  );
  await uploadPage.goto();
  await uploadPage.uploadFilesExpectingRequest(
    Array.from({ length: 2 }, () => ({
      ...createUniquePng(),
      mimeType: 'image/png',
    })),
  );
  await expect(uploadPage.retryFailedButton).toBeVisible();
  await expect(uploadPage.createCollectionButton).toBeVisible();

  const release = Promise.withResolvers<void>();
  const created = Promise.withResolvers<string>();
  await page.route(/\/api\/collection$/, async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    const response = await route.fetch();
    expect(response.ok()).toBe(true);
    const payload: { id?: string; data?: { id?: string } } =
      await response.json();
    const id = payload.id ?? payload.data?.id;
    if (!id) throw new Error('Expected created collection ID');
    created.resolve(id);
    await release.promise;
    await route.fulfill({ response });
  });

  try {
    await uploadPage.collectionNameInput.fill(
      `Retry collection ${crypto.randomUUID()}`,
    );
    await uploadPage.createCollectionButton.click();
    const id = await created.promise;
    await expect(uploadPage.retryFailedButton).toBeDisabled();
    release.resolve();
    await expect(uploadPage.collectionCreatedHeading).toBeVisible();
    await expect(uploadPage.retryFailedButton).toBeEnabled();
    await uploadPage.retryFailedButton.click();
    await expect(uploadPage.retryFailedButton).toBeHidden();
    await expect(uploadPage.uploadMoreButton).toBeVisible();
    const ids = (await api.content.listHistoryIds()).filter(
      (image) => !before.has(image),
    );
    expect(ids).toHaveLength(2);
    await expect
      .poll(async () =>
        (await api.content.getCollectionItems(id))
          .map((item) => item.itemId)
          .sort(),
      )
      .toEqual(ids.sort());
    expect(
      (await api.content.listCollections())
        .map((collection) => collection.id)
        .filter((collection) => !collections.has(collection)),
    ).toEqual([id]);
  } finally {
    release.resolve();
  }
});
