import type { Download } from '@playwright/test';
import { readFile } from 'node:fs/promises';

import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';

const END_OF_CENTRAL_DIRECTORY_SIZE = 22;

const readDownload = async (download: Download): Promise<Buffer> => {
  const path = await download.path();

  if (path === null) {
    throw new Error('The downloaded archive is not available on disk');
  }

  return readFile(path);
};

const expectZipWithEntries = (contents: Buffer, entries: number): void => {
  expect(contents.subarray(0, 4).toString('latin1')).toBe('PK\x03\x04');

  const end = contents.length - END_OF_CENTRAL_DIRECTORY_SIZE;

  expect(contents.readUInt32LE(end)).toBe(0x06054b50);
  expect(contents.readUInt16LE(end + 10)).toBe(entries);
};

const seedCollection = async (
  api: ApiClient,
  name: string,
): Promise<string> => {
  const collectionId = await api.content.createCollection({ name });

  for (let index = 0; index < 2; index++) {
    const imageId = await api.content.uploadImage({ isPublic: false });
    await api.content.addMediaToCollection(collectionId, imageId);
  }

  return collectionId;
};

test.describe('Collection download', () => {
  test('owner downloads every collection image as a ZIP archive', async ({
    api,
    page,
  }) => {
    const name = `Download ${Date.now()}`;
    const collectionId = await seedCollection(api, name);

    await page.goto(`/collection/${collectionId}`);

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('link', { name: 'Download all' }).click(),
    ]);

    expect(download.suggestedFilename()).toBe(`${name}.zip`);
    expectZipWithEntries(await readDownload(download), 2);
  });
});

test.describe('Collection download as a guest', { tag: '@anonymous' }, () => {
  test('guest cannot download an unpublished share', async ({ api, page }) => {
    const collectionId = await seedCollection(api, `Unpublished ${Date.now()}`);
    const share = await api.shares.createCollectionShare(collectionId);
    await api.shares.unpublishShare(share.shareId);

    const response = await page.request.get(
      `/api/collections/${collectionId}/download`,
    );
    expect(response.status()).toBe(404);
  });

  test('guest can download a protected share only after unlocking', async ({
    api,
    page,
    sharePage,
  }) => {
    const password = 'SharePass123!';
    const collectionId = await seedCollection(api, `Protected ${Date.now()}`);
    const share = await api.shares.createCollectionShare(collectionId);
    await api.shares.setSharePassword(share.shareId, password);
    await api.shares.publishShare(share.shareId);

    const locked = await page.request.get(
      `/api/collections/${collectionId}/download`,
    );
    expect(locked.status()).toBe(423);
    await page.goto(`/collection/${collectionId}`);
    await expect(sharePage.protectedHeading).toBeVisible();
    await sharePage.unlock(password);
    await expect(sharePage.protectedHeading).toBeHidden();

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('link', { name: 'Download all' }).click(),
    ]);
    expectZipWithEntries(await readDownload(download), 2);
  });

  test('guest downloads a shared collection', async ({ api, page }) => {
    const name = `Shared download ${Date.now()}`;
    const collectionId = await seedCollection(api, name);
    const share = await api.shares.createCollectionShare(collectionId);
    await api.shares.publishShare(share.shareId);

    await page.goto(`/collection/${collectionId}`);
    await expect(
      page.getByRole('heading', { name, exact: true }),
    ).toBeVisible();

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('link', { name: 'Download all' }).click(),
    ]);

    expect(download.suggestedFilename()).toBe(`${name}.zip`);
    expectZipWithEntries(await readDownload(download), 2);
  });
});
