import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { UploadPage } from '../pages/UploadPage';

const TARGET_TAG = 'tv';

test.describe('Upload tags option search', { tag: '@sc-1000' }, () => {
  test('does not offer to create a tag that is already listed', async ({
    signIn,
  }) => {
    const account = unique('uptagexist');
    const api = await provisionUser(account);
    await api.content.createTag(TARGET_TAG);

    const page = await signIn(account);
    const uploadPage = new UploadPage(page);
    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.searchTags(TARGET_TAG);

    await expect(uploadPage.tagsPickerItem(TARGET_TAG)).toBeVisible();
    await expect(uploadPage.createRow(TARGET_TAG)).toHaveCount(0);
  });
});
