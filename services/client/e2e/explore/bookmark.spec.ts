import { expect, test } from '@e2e/fixtures/auth.fixture';
import { openers } from '@e2e/pages/MediaFeedPage';

test.describe('Explore bookmark', () => {
  for (const outcome of ['success', 'failure'] as const) {
    test(`a fresh description survives a pending bookmark ${outcome}`, async ({
      actor,
      explorePage,
      page,
    }) => {
      await page.route('**/*', (route) => {
        if (route.request().resourceType() === 'eventsource')
          return route.abort();
        return route.fallback();
      });
      const owner = await actor('owner');
      const imageId = await owner.content.uploadImage({ isPublic: true });
      const description = {
        before: `Before pending save ${imageId}`,
        after: `Updated while saving ${imageId}`,
      } as const;
      await owner.content.updateImage(imageId, {
        description: description.before,
      });
      const { displayName } = (await owner.users.getMe()).data;
      await page.goto(
        `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
      );
      await openers(explorePage.cardFor(imageId)).click();
      const post = explorePage.viewer.locator(`[data-post-id="${imageId}"]`);
      const bookmark = post.locator('button[aria-pressed]');
      const path = `**/api/image/${imageId}/bookmark`;
      const release = Promise.withResolvers<void>();
      await page.route(
        path,
        async (route) => {
          await release.promise;
          if (outcome === 'failure') {
            await route.fulfill({ status: 500, body: '{}' });
            return;
          }
          await route.continue();
        },
        { times: 1 },
      );

      try {
        const request = page.waitForRequest(path);
        await bookmark.click();
        await request;
        await owner.content.updateImage(imageId, {
          description: description.after,
        });
        await explorePage.closeViewer();
        await page.getByRole('link', { name: 'History', exact: true }).click();
        await page.waitForURL('**/history');
        await page.getByRole('link', { name: 'Explore', exact: true }).click();
        await page.waitForURL('**/explore');
        await openers(explorePage.cardFor(imageId)).click();
        await expect(
          post.getByText(description.after, { exact: true }),
        ).toBeVisible();
      } finally {
        release.resolve();
      }

      await expect(bookmark).toBeEnabled();
      await expect(bookmark).toHaveAttribute(
        'aria-pressed',
        String(outcome === 'success'),
      );
      await expect(
        post.getByText(description.after, { exact: true }),
      ).toBeVisible();
    });
  }

  test('shares an optimistic bookmark and pending state between card and viewer', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    const card = explorePage.cardFor(imageId).locator('button[aria-pressed]');
    await openers(explorePage.cardFor(imageId)).click();
    const viewer = explorePage.viewer
      .locator(`[data-post-id="${imageId}"]`)
      .locator('button[aria-pressed]');
    const path = `**/api/image/${imageId}/bookmark`;
    const release = Promise.withResolvers<void>();
    await page.route(
      path,
      async (route) => {
        await release.promise;
        await route.continue();
      },
      { times: 1 },
    );

    try {
      const request = page.waitForRequest(path);
      await viewer.click();
      await request;
      await expect(card).toBeDisabled();
      await expect(card).toHaveAttribute('aria-pressed', 'true');
      await expect(viewer).toBeDisabled();
    } finally {
      release.resolve();
    }

    await expect(card).toBeEnabled();
    await expect(viewer).toBeEnabled();
    await expect(card).toHaveAttribute('aria-pressed', 'true');
  });

  test('a delayed save stays with its original post after navigating', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    await owner.content.uploadImage({ isPublic: true });
    await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await explorePage.openFirstItem();
    const first = explorePage.currentPost();
    if (!first) throw new Error('Expected an open post');
    const save = page.locator(`[data-post-id="${first}"] button[aria-pressed]`);
    const path = `**/api/image/${first}/bookmark`;
    const release = Promise.withResolvers<void>();
    await page.route(
      path,
      async (route) => {
        await release.promise;
        await route.continue();
      },
      { times: 1 },
    );

    try {
      const request = page.waitForRequest(path);
      await save.click();
      expect((await request).method()).toBe('POST');
      await explorePage.nextItem();
    } finally {
      release.resolve();
    }

    await expect(save).toBeEnabled();
    await expect(save).toHaveAttribute('aria-pressed', 'true');
    await expect
      .soft(
        explorePage.viewer.getByRole('button', {
          name: 'Save',
          pressed: false,
        }),
      )
      .toBeVisible();
    await explorePage.closeViewer();
    await expect(save).toHaveCount(0);
    await openers(explorePage.cardFor(first)).click();
    await expect(save).toHaveAttribute('aria-pressed', 'true');
  });

  test('a stale bookmark edit yields to fresher server data after navigating back', async ({
    actor,
    api,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    const bookmark = explorePage.viewer
      .locator(`[data-post-id="${imageId}"]`)
      .locator('button[aria-pressed]');

    await openers(explorePage.cardFor(imageId)).click();
    await explorePage.toggleBookmark(bookmark, 'true');
    await explorePage.toggleBookmark(bookmark, 'false');
    await explorePage.closeViewer();
    await api.content.bookmarkImage(imageId);

    await page.getByRole('link', { name: 'History', exact: true }).click();
    await page.waitForURL('**/history');
    await page.goBack();
    await page.waitForURL(/\/explore\?/);
    await openers(explorePage.cardFor(imageId)).click();
    await expect(bookmark).toHaveAttribute('aria-pressed', 'true');
  });

  test('saves and removes a bookmark from the viewer', async ({
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const bookmarkButton = explorePage.viewer
      .locator(`[data-post-id="${imageId}"]`)
      .locator('button[aria-pressed]');
    await expect(bookmarkButton).toHaveAttribute('aria-pressed', 'false');

    await explorePage.toggleBookmark(bookmarkButton, 'true');
    await expect(bookmarkButton).toHaveAttribute(
      'aria-label',
      'Remove bookmark',
    );

    await explorePage.toggleBookmark(bookmarkButton, 'false');
    await expect(bookmarkButton).toHaveAttribute('aria-label', 'Save');
  });
});
