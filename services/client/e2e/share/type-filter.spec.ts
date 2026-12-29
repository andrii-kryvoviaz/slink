import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { SharesPage } from '../pages/SharesPage';

test.describe('My shares by type', { tag: '@sc-1218' }, () => {
  test('lists, filters by type and opens image and collection shares', async ({
    browser,
  }) => {
    const owner = unique('typed-links');
    const api = await provisionUser(owner);
    const imageId = await api.content.uploadImage({ isPublic: false });
    const name = unique('shared-set').username;
    const collectionId = await api.content.createCollection({ name });
    const image = await api.shares.publishImageShare(imageId);
    const collection = await api.shares.publishCollectionShare(collectionId);

    await using context = await signInContext(browser, owner);
    const page = await context.newPage();
    const shares = new SharesPage(page);
    await shares.goto();

    const imageRow = shares.rowForImage(imageId);
    const collectionRow = shares.rowByName(name);
    const rows = page.locator('main tbody tr');
    await expect(rows).toHaveCount(2);
    await expect(imageRow).toHaveCount(1);
    await expect(collectionRow).toHaveCount(1);

    const choose = async (current: string, next: string) => {
      const option = page.getByRole('option', { name: next });
      await shares.clickUntil(
        page.getByRole('combobox').filter({ hasText: current }),
        option,
      );
      await option.click();
    };

    await choose('All types', 'Images');
    await expect(rows).toHaveCount(1);
    await expect(imageRow).toHaveCount(1);

    await choose('Images', 'Collections');
    await expect(rows).toHaveCount(1);
    await expect(collectionRow).toHaveCount(1);

    await choose('Collections', 'All types');
    await expect(rows).toHaveCount(2);

    await using visitor = await browser.newContext();
    const shared = await visitor.newPage();

    const picture = await shared.goto(image.shareUrl);
    expect(picture?.status()).toBe(200);
    expect(picture?.headers()['content-type']).toBe('image/png');

    await shared.goto(collection.shareUrl);
    await expect(shared).toHaveURL(new RegExp(`/collection/${collectionId}$`));
    await expect(shared.getByRole('heading', { name })).toBeVisible();
  });
});
