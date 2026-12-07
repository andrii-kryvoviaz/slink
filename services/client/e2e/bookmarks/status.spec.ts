import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

const statusOf = (client: ApiClient, imageId: string) =>
  fetch(`${API_URL}/api/image/${imageId}/bookmark/status`, {
    headers: { Authorization: `Bearer ${client.token}` },
  });

test.describe('Bookmark status', () => {
  test('answers 404 to a non-owner once the bookmarked image turns private', async ({
    actor,
  }) => {
    const owner = await actor('owner');
    const nonOwner = await actor('nonowner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    await nonOwner.content.bookmarkImage(imageId);

    const visible = await statusOf(nonOwner, imageId);
    expect(visible.status).toBe(200);
    expect(await visible.json()).toEqual({
      isBookmarked: true,
      bookmarkCount: 1,
    });

    await owner.content.setMediaVisibility([imageId], false);

    expect((await statusOf(nonOwner, imageId)).status).toBe(404);

    const own = await statusOf(owner, imageId);
    expect(own.status).toBe(200);
    expect(await own.json()).toEqual({ isBookmarked: false, bookmarkCount: 1 });
  });
});
