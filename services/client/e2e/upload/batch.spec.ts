import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { createUniquePng } from '@e2e/helpers/uniqueImage';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import { UploadPage } from '@e2e/pages/UploadPage';

const chunk = /\/api\/upload\/chunked\/[^/]+\/\d+/;

const files = () =>
  Array.from({ length: 2 }, () => ({
    ...createUniquePng(),
    mimeType: 'image/png',
  }));

test('a cancelled batch allows another upload to complete', async ({
  page,
  uploadPage,
}) => {
  const release = Promise.withResolvers<void>();
  let held = 0;
  let holding = true;
  await page.route(chunk, async (route) => {
    if (route.request().method() !== 'PUT') return route.fallback();
    if (holding) {
      held += 1;
      await release.promise;
    }
    await route.continue();
  });

  try {
    await uploadPage.goto();
    await uploadPage.uploadFilesExpectingRequest(files());
    await expect.poll(() => held).toBe(2);
    await uploadPage.cancelButton.click();
    await expect(uploadPage.heading).toBeVisible();
    holding = false;
    release.resolve();
    await uploadPage.uploadSingleImage();
    await uploadPage.waitForUploadComplete();
  } finally {
    release.resolve();
  }
});

test('cancelling a new batch preserves an upload from the previous page', async ({
  page,
  uploadPage,
  api,
}) => {
  const release = Promise.withResolvers<void>();
  let held = 0;
  let original = '';
  const cancelled: string[] = [];
  page.on('requestfailed', (request) => {
    if (request.url() === original) cancelled.push(request.url());
  });
  await page.route(chunk, async (route) => {
    if (route.request().method() !== 'PUT') return route.fallback();
    held += 1;
    if (!original) original = route.request().url();
    await release.promise;
    await route.continue();
  });

  try {
    await uploadPage.goto();
    await uploadPage.uploadSingleImage();
    await expect.poll(() => held).toBe(1);
    await page.getByRole('link', { name: 'History', exact: true }).click();
    await expect(page).toHaveURL(/\/history$/);
    await page.locator('a[href="/upload"]').first().click();
    await expect(uploadPage.heading).toBeVisible();
    await uploadPage.uploadFilesExpectingRequest(files());
    await expect.poll(() => held).toBe(3);
    await uploadPage.cancelButton.click();
    await expect(uploadPage.heading).toBeVisible();
    expect(cancelled).toEqual([]);

    const completed = page.waitForResponse(
      (response) => response.url() === original && response.ok(),
    );
    release.resolve();
    const response = await completed;
    const payload: { id?: string; data?: { id?: string } } =
      await response.json();
    const id = payload.id ?? payload.data?.id;
    if (!id) throw new Error('Expected completed image ID');
    await expect.poll(() => api.content.listHistoryIds()).toContain(id);
    expect(cancelled).toEqual([]);
    await expect(page).toHaveURL(/\/upload$/);
    await expect(uploadPage.heading).toBeVisible();
  } finally {
    release.resolve();
  }
});

test('an expired account cancels its background upload without replacing the application frame', async ({
  browser,
  baseURL,
  actor,
}) => {
  const owner = await actor('upload-scope');
  const image = await owner.content.uploadImage({ isPublic: true });
  const account = unique('upload-expiry');
  await provisionUser(account);
  const context = await signInContext(browser, account);
  const page = await context.newPage();
  const uploadPage = new UploadPage(page);
  const release = Promise.withResolvers<void>();
  let pending = '';
  const cancelled: string[] = [];
  page.on('requestfailed', (request) => {
    if (request.url() === pending) cancelled.push(request.url());
  });
  await page.route(chunk, async (route) => {
    if (route.request().method() !== 'PUT') return route.fallback();
    pending = route.request().url();
    await release.promise;
    await route.continue();
  });
  try {
    await uploadPage.goto();
    await uploadPage.uploadSingleImage();
    await expect.poll(() => pending).not.toBe('');
    await page.locator('a[href="/explore"]').first().click();
    const explore = new ExplorePage(page);
    await explore
      .cardFor(image)
      .getByRole('button', { name: /^View image / })
      .click();
    await expect(explore.viewer).toBeVisible();
    const bookmark = explore.viewer
      .locator(`[data-post-id="${image}"]`)
      .getByRole('button', { name: 'Save', exact: true });
    await expect(bookmark).toBeVisible();
    const header = await page
      .locator('[data-slot="sidebar-inset"] > header')
      .elementHandle();
    const logout = await context.request.post('/profile/logout', {
      form: {},
      headers: { origin: new URL(baseURL!).origin, accept: 'text/html' },
      maxRedirects: 0,
    });
    expect(logout.status()).toBe(302);
    await page.route(
      `**/api/image/${image}/bookmark`,
      async (route) => {
        const response = await route.fetch();
        await route.fulfill({
          response,
          headers: { ...response.headers(), 'x-auth-refreshed': 'true' },
        });
      },
      { times: 1 },
    );
    await bookmark.click();
    await expect(page.locator('header a[href="/profile/login"]')).toBeVisible();
    expect(await header!.evaluate((element) => element.isConnected)).toBe(true);
    release.resolve();
    await expect.poll(() => cancelled).toContain(pending);
  } finally {
    release.resolve();
    await context.close();
  }
});
