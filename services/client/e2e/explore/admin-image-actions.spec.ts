import { expect, test } from '../fixtures/auth.fixture';

test.describe('Explore admin image actions', () => {
  test('an admin makes another user image private', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: false });
    await owner.content.setMediaVisibility([imageId], true);
    const { displayName } = (await owner.users.getMe()).data;

    await page.goto(`/explore?search=${displayName}&searchBy=user`);
    await expect(explorePage.cardFor(imageId)).toBeVisible();
    await explorePage.switchViewMode('List');

    const row = explorePage.rowFor(imageId);
    const makePrivate = page.getByRole('menuitem', { name: 'Make Private' });
    await explorePage.clickUntil(row.getByLabel('Image actions'), makePrivate);

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/admin/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );
    await makePrivate.click();

    const response = await patchResponse;
    expect(response.ok()).toBe(true);

    const { data } = await owner.content.getImage(imageId);
    expect(data).toMatchObject({ data: { isPublic: false } });
  });
});
