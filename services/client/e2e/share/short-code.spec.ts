import type { APIRequestContext } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

const timing = { expiry: 3_000, settle: 15_000 } as const;

const resolve = async (
  request: APIRequestContext,
  prefix: 'i' | 'c',
  code: string | null,
) => {
  expect(code).not.toBeNull();

  const response = await request.get(`${API_URL}/${prefix}/${code}`, {
    maxRedirects: 0,
  });

  return response.status();
};

test.describe('Short code availability', { tag: '@anonymous' }, () => {
  test('redirects a published image short code', async ({ api, request }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const share = await api.shares.publishImageShare(imageId);

    expect(await resolve(request, 'i', api.shares.getShortCode(share))).toBe(
      302,
    );
  });

  test('returns 404 for an unpublished image short code', async ({
    api,
    request,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const share = await api.shares.publishImageShare(imageId);
    await api.shares.unpublishShare(share.shareId);

    expect(await resolve(request, 'i', api.shares.getShortCode(share))).toBe(
      404,
    );
  });

  test('returns 404 for an expired image short code', async ({
    api,
    request,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const share = await api.shares.publishImageShare(imageId);
    const code = api.shares.getShortCode(share);

    const expiresAt = new Date((await api.serverTime()) + timing.expiry);
    await api.shares.setShareExpiration(share.shareId, expiresAt.toISOString());

    await expect
      .poll(() => resolve(request, 'i', code), { timeout: timing.settle })
      .toBe(404);
  });

  test('returns 404 for an unpublished collection short code', async ({
    api,
    request,
  }) => {
    const collectionId = await api.content.createCollection({
      name: `Unpublished Collection ${Date.now()}`,
    });
    const share = await api.shares.publishCollectionShare(collectionId);
    await api.shares.unpublishShare(share.shareId);

    expect(await resolve(request, 'c', api.shares.getShortCode(share))).toBe(
      404,
    );
  });

  test('redirects a published password-protected image short code', async ({
    api,
    request,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const share = await api.shares.publishImageShare(imageId);
    await api.shares.setSharePassword(share.shareId, 'short-code-secret');

    expect(await resolve(request, 'i', api.shares.getShortCode(share))).toBe(
      302,
    );
  });
});

test.describe('Short code resolution', { tag: '@anonymous' }, () => {
  test('resolves a published image short code to the image content', async ({
    page,
    api,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const share = await api.shares.publishImageShare(imageId);
    const code = api.shares.getShortCode(share);
    expect(code).not.toBeNull();

    const response = await page.goto(`/i/${code}`);
    await expect(page).toHaveURL(/\/image\/[0-9a-fA-F-]+\.[a-z0-9]+/);
    await expect(page).not.toHaveURL(/\/image\/unavailable/);
    expect(response?.headers()['content-type']).toContain('image');
  });

  test('resolves a published collection short code to the collection page', async ({
    page,
    api,
  }) => {
    const collectionName = `Shared Collection ${Date.now()}`;
    const collectionId = await api.content.createCollection({
      name: collectionName,
    });
    const imageId = await api.content.uploadImage({ isPublic: true });
    await api.content.addImageToCollection(collectionId, imageId);

    const share = await api.shares.publishCollectionShare(collectionId);
    const code = api.shares.getShortCode(share);
    expect(code).not.toBeNull();

    await page.goto(`/c/${code}`);
    await expect(page).toHaveURL(/\/collection\//);
    await expect(page).not.toHaveURL(/\/image\/unavailable/);
    await expect(
      page.getByRole('heading', { name: collectionName }),
    ).toBeVisible();
  });

  test('rejects an image short code with path separators', async ({
    request,
  }) => {
    const response = await request.get('/i/..%2Fapi%2Fhealth', {
      maxRedirects: 0,
    });

    expect(response.url()).toContain('/i/..%2Fapi%2Fhealth');
    expect(response.status()).toBe(400);
  });

  test('does not redirect a collection short code with path separators', async ({
    api,
    request,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const share = await api.shares.publishImageShare(imageId);
    const code = api.shares.getShortCode(share);
    expect(code).not.toBeNull();

    const response = await request.get(`/c/..%2Fi%2F${code}`, {
      maxRedirects: 0,
    });

    expect(response.url()).toContain(`/c/..%2Fi%2F${code}`);
    expect(response.status()).toBe(200);
    expect(response.headers()['location']).toBeUndefined();
  });
});
