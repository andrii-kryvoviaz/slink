import type { Browser, BrowserContext, Request } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import { seedCollectionsAhead } from '../helpers/collections';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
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
  let context: BrowserContext | undefined;
  let account: Account;

  test.beforeAll(async () => {
    account = unique('upcolsrch');
    const api = await provisionUser(account);
    await seedCollectionsAhead(api, TARGET_COLLECTION);
  });

  test.afterEach(async () => {
    await context?.close();
    context = undefined;
  });

  const open = async (browser: Browser) => {
    context = await signInContext(browser, account);
    const page = await context.newPage();
    const upload = new UploadPage(page);
    await upload.goto();
    await expect(upload.heading).toBeVisible();
    return upload;
  };

  test('selects collections created in the dialog and directly from a search', async ({
    browser,
  }) => {
    const upload = await open(browser);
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

  test('finds a collection past the first fifty by searching on the server', async ({
    browser,
  }) => {
    const uploadPage = await open(browser);
    const searched = uploadPage.page.waitForRequest(
      isCollectionSearchFor(TARGET_COLLECTION),
      { timeout: 15000 },
    );
    await uploadPage.searchCollections(TARGET_COLLECTION);
    await searched;

    const row = uploadPage.collectionsPickerItem(TARGET_COLLECTION);
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'false');
  });

  test('does not offer to create a collection that is already listed', async ({
    browser,
  }) => {
    const uploadPage = await open(browser);

    await uploadPage.searchCollections(TARGET_COLLECTION);

    await expect(
      uploadPage.collectionsPickerItem(TARGET_COLLECTION),
    ).toBeVisible();
    await expect(uploadPage.createRow(TARGET_COLLECTION)).toHaveCount(0);
  });
});
