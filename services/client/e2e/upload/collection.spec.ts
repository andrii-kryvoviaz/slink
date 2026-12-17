import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniquePng } from '@e2e/helpers/uniqueImage';
import type { Route } from '@playwright/test';

const limits = { images: 2 } as const;

test('a late publication from the previous upload collection cannot replace the current publication', async ({
  page,
  uploadPage,
  api,
}) => {
  const pending = Promise.withResolvers<Route>();
  await page.route(/\/api\/collection\/[^/]+\/share$/, pending.resolve, {
    times: 1,
  });
  await uploadPage.goto();
  await uploadPage.uploadMultipleImages(limits.images);
  await expect(uploadPage.createCollectionButton).toBeVisible();
  await uploadPage.collectionNameInput.fill(`First ${crypto.randomUUID()}`);
  await uploadPage.createCollectionButton.click();
  await expect(uploadPage.collectionCreatedHeading).toBeVisible();
  await uploadPage.createPublicationButton.click();
  const route = await pending.promise;
  const first = await route.fetch();
  expect(first.ok()).toBe(true);
  let released = false;
  try {
    await uploadPage.uploadMoreButton.click();
    await uploadPage.uploadMultipleImages(limits.images);
    await expect(uploadPage.createCollectionButton).toBeVisible();
    await uploadPage.collectionNameInput.fill(`Second ${crypto.randomUUID()}`);
    const created = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname === '/api/collection' &&
        response.request().method() === 'POST' &&
        response.ok(),
    );
    await uploadPage.createCollectionButton.click();
    const payload: { id?: string; data?: { id?: string } } = await (
      await created
    ).json();
    const id = payload.id ?? payload.data?.id;
    if (!id) throw new Error('Expected created collection ID');
    const collection = { id };
    await expect(uploadPage.collectionCreatedHeading).toBeVisible();
    const published = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        new URL(response.url()).pathname ===
          `/api/collection/${collection.id}/share` &&
        response.ok(),
    );
    await uploadPage.createPublicationButton.click();
    const publication: { shareId?: string; data?: { shareId?: string } } =
      await (await published).json();
    const shareId = publication.shareId ?? publication.data?.shareId;
    if (!shareId) throw new Error('Expected publication ID');
    const share = { shareId };
    const unpublish = page.getByRole('button', {
      name: 'Unpublish',
      exact: true,
    });
    await expect(unpublish).toBeVisible();
    const late = page.waitForResponse(
      (response) => response.request() === route.request(),
    );
    await route.fulfill({ response: first });
    released = true;
    await (await late).finished();
    const removed = page.waitForResponse(
      (response) =>
        response.request().method() === 'PUT' &&
        new URL(response.url()).pathname ===
          `/api/share/${share.shareId}/unpublish` &&
        response.ok(),
    );
    await unpublish.click();
    await removed;
    await expect(uploadPage.createPublicationButton).toBeVisible();
    await expect
      .poll(() => api.content.getCollectionSharing(collection.id))
      .toBeNull();
  } finally {
    if (!released) await route.fulfill({ response: first });
  }
});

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
