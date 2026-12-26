import type { Request } from '@playwright/test';

import { type SignIn, expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import { seedCollectionsAhead } from '../helpers/collections';
import { provisionUser } from '../helpers/provisioning';
import { CollectionsPage } from '../pages/CollectionsPage';
import { UploadPage } from '../pages/UploadPage';

const TARGET_COLLECTION = 'Harbor Archive';

const isCollectionSearchFor = (term: string) => (request: Request) => {
  const url = new URL(request.url());

  return (
    request.method() === 'GET' &&
    url.pathname === '/api/collections' &&
    url.searchParams.get('searchTerm') === term
  );
};

test.describe('Upload collections option search', { tag: '@sc-1000' }, () => {
  let account: Account;

  test.beforeAll(async () => {
    account = unique('upcolsrch');
    const api = await provisionUser(account);
    await seedCollectionsAhead(api, TARGET_COLLECTION);
  });

  const open = async (signIn: SignIn) => {
    const page = await signIn(account);
    const upload = new UploadPage(page);
    await upload.goto();
    await expect(upload.heading).toBeVisible();
    return upload;
  };

  test('selects collections created in the dialog and directly from a search', async ({
    signIn,
  }) => {
    const upload = await open(signIn);
    await upload.searchCollections('');
    const name = `Upload ${Date.now()}`;
    await new CollectionsPage(upload.page).createIn(
      upload.collectionsPicker,
      name,
    );
    await expect(upload.collectionsPickerItem(name)).toHaveAttribute(
      'aria-pressed',
      'true',
    );

    const quick = `Quick ${Date.now()}`;
    await upload.collectionsSearchInput.fill(quick);
    await upload.createRow(quick).click();
    await expect(upload.collectionsPickerItem(quick)).toHaveAttribute(
      'aria-pressed',
      'true',
    );
  });

  test('finds a collection past the first fifty on the server and does not offer to create it', async ({
    signIn,
  }) => {
    const uploadPage = await open(signIn);
    const searched = uploadPage.page.waitForRequest(
      isCollectionSearchFor(TARGET_COLLECTION),
      { timeout: 15000 },
    );
    await uploadPage.searchCollections(TARGET_COLLECTION);
    await searched;

    const row = uploadPage.collectionsPickerItem(TARGET_COLLECTION);
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'false');
    await expect(uploadPage.createRow(TARGET_COLLECTION)).toHaveCount(0);
  });
});
