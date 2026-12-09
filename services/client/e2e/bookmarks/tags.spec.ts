import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

type ListedImage = { id?: string; tags?: Array<{ id?: string }> };

const tagIdsOf = async (
  client: ApiClient,
  path: string,
  imageOf: (item: Record<string, unknown>) => ListedImage | undefined,
  imageId: string,
) => {
  const response = await fetch(`${API_URL}${path}`, {
    headers: { Authorization: `Bearer ${client.token}` },
  });
  expect(response.ok).toBe(true);

  const body = (await response.json()) as {
    data?: Array<Record<string, unknown>>;
  };
  const image = (body.data ?? [])
    .map(imageOf)
    .find((candidate) => candidate?.id === imageId);
  expect(image).toBeDefined();

  return (image?.tags ?? []).map((tag) => tag.id);
};

const bookmarkedTagIds = (client: ApiClient, imageId: string) =>
  tagIdsOf(
    client,
    '/api/bookmarks',
    (item) => item.image as ListedImage | undefined,
    imageId,
  );

const historyTagIds = (client: ApiClient, imageId: string) =>
  tagIdsOf(
    client,
    '/api/images/history?limit=100',
    (item) => item as ListedImage,
    imageId,
  );

test.describe('Bookmarked image tags', () => {
  test('leaves the owner tags out of a non-owner bookmark listing', async ({
    actor,
  }) => {
    const owner = await actor('owner');
    const nonOwner = await actor('nonowner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const tagId = await owner.content.createTag(`ownertag${Date.now()}`);
    await owner.content.tagImage(imageId, tagId);
    await nonOwner.content.bookmarkImage(imageId);

    expect(await historyTagIds(owner, imageId)).toEqual([tagId]);
    expect(await bookmarkedTagIds(nonOwner, imageId)).toEqual([]);
  });
});
