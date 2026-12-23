import { expect, test } from '@e2e/fixtures/auth.fixture';

const limits = { page: 12 } as const;

test.describe('Image bookmarkers panel', () => {
  test('stays visible while the next page of bookmarkers loads', async ({
    hold,
    api,
    actor,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const names: string[] = [];
    for (let index = 0; index <= limits.page; index++) {
      const person = await actor('bookmarker');
      await person.content.bookmarkImage(imageId);
      names.push((await person.users.getMe()).data.displayName);
    }
    const path = `/api/image/${imageId}/bookmarkers`;
    const listing = await hold(
      (url) => url.pathname === path && url.searchParams.has('cursor'),
      'GET',
    );

    await imageInfoPage.goto(imageId);
    await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    const summary = page.getByRole('button', {
      name: new RegExp(`^Bookmarked By ${names.length} people`, 'i'),
    });
    await expect(summary).toBeVisible();
    if ((await summary.getAttribute('aria-expanded')) === 'false') {
      await summary.click();
    }
    const more = page.getByRole('button', { name: 'Show 1 more' });
    await expect(more).toBeVisible();

    await more.click();
    await listing.started;
    await expect(summary).toBeVisible();
    await expect(summary).toHaveAttribute('aria-expanded', 'true');
    listing.release();

    for (const name of names) {
      await expect(page.getByText(name, { exact: true })).toBeVisible();
    }
    await expect(more).toBeHidden();
  });
});
