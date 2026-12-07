import { expect, test } from '../fixtures/auth.fixture';

test.describe('Bookmark removal', () => {
  test('shows the bookmark removed once the open image turns private', async ({
    page,
    bookmarksPage,
    api,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    await api.content.bookmarkImage(imageId);

    await bookmarksPage.goto();
    await bookmarksPage.clickUntil(
      bookmarksPage.cardFor(imageId),
      bookmarksPage.viewer,
    );

    const post = bookmarksPage.viewer.locator(`[data-post-id="${imageId}"]`);
    const button = post.getByRole('button', {
      name: 'Remove bookmark',
      exact: true,
    });
    await expect(button).toHaveAttribute('aria-pressed', 'true');

    await owner.content.setMediaVisibility([imageId], false);

    const removal = page.waitForResponse(
      (response) =>
        response.request().method() === 'DELETE' &&
        new URL(response.url()).pathname === `/api/image/${imageId}/bookmark`,
    );
    await button.click();
    expect((await removal).ok()).toBe(true);

    await expect(post).toHaveCount(0);
    await expect(bookmarksPage.cardFor(imageId)).toHaveCount(0);
    await expect(
      bookmarksPage
        .toastMessages()
        .filter({ hasText: 'Failed to update bookmark' }),
    ).toHaveCount(0);
  });
});
