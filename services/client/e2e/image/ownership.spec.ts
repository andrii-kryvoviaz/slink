import { expect, test } from '@e2e/fixtures/auth.fixture';

test.describe('Image page ownership', { tag: '@sc-1226' }, () => {
  test('a viewable image of another user is refused with a way back to the uploads', async ({
    actor,
    page,
  }) => {
    const author = await actor('ownership-author');
    const imageId = await author.content.uploadImage({ isPublic: true });

    const response = await page.goto(`/info/${imageId}`);

    expect(response?.status()).toBe(403);
    await expect(
      page.getByRole('heading', {
        name: 'You do not have permission to access this resource',
      }),
    ).toBeVisible();
    await expect(
      page.getByRole('link', { name: 'Take me to my Uploads' }),
    ).toHaveAttribute('href', '/history');
  });

  test('an owner opens a link to an own post the feed did not load', async ({
    api,
    explorePage,
    page,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const search = `missing${crypto.randomUUID()}`;

    await page.goto(`/explore?search=${search}&post=${imageId}`);

    await expect(explorePage.viewer).toBeVisible();
    await expect.poll(() => explorePage.currentPost()).toBe(imageId);
  });
});
