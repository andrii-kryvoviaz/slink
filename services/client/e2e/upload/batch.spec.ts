import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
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
  hold,
  page,
  uploadPage,
}) => {
  const chunks = await hold(chunk, 'PUT', { every: true });
  let sent = 0;
  page.on('request', (request) => {
    if (chunk.test(request.url())) sent += 1;
  });

  await uploadPage.goto();
  await uploadPage.uploadFilesExpectingRequest(files());
  await expect.poll(() => sent).toBe(2);
  await uploadPage.cancelButton.click();
  await expect(uploadPage.heading).toBeVisible();
  chunks.release();
  await uploadPage.uploadSingleImage();
  await uploadPage.waitForUploadComplete();
});

test('cancelling a new batch preserves an upload from the previous page', async ({
  hold,
  page,
  uploadPage,
  api,
}) => {
  const chunks = await hold(chunk, 'PUT', { every: true });
  const sent: string[] = [];
  page.on('request', (request) => {
    if (chunk.test(request.url())) sent.push(request.url());
  });
  const cancelled: string[] = [];
  page.on('requestfailed', (request) => cancelled.push(request.url()));

  await uploadPage.goto();
  await uploadPage.uploadSingleImage();
  const original = (await chunks.started).request().url();
  await page.getByRole('link', { name: 'History', exact: true }).click();
  await expect(page).toHaveURL(/\/history$/);
  await page.locator('a[href="/upload"]').first().click();
  await expect(uploadPage.heading).toBeVisible();
  await uploadPage.uploadFilesExpectingRequest(files());
  await expect.poll(() => sent.length).toBe(3);
  await uploadPage.cancelButton.click();
  await expect(uploadPage.heading).toBeVisible();
  expect(cancelled).not.toContain(original);

  const completed = page.waitForResponse(
    (response) => response.url() === original && response.ok(),
  );
  chunks.release();
  const response = await completed;
  const payload: { id?: string; data?: { id?: string } } =
    await response.json();
  const id = payload.id ?? payload.data?.id;
  if (!id) throw new Error('Expected completed image ID');
  await expect.poll(() => api.content.listHistoryIds()).toContain(id);
  expect(cancelled).not.toContain(original);
  await expect(page).toHaveURL(/\/upload$/);
  await expect(uploadPage.heading).toBeVisible();
});

test('an expired account cancels its background upload without replacing the application frame', async ({
  hold,
  signIn,
  baseURL,
  actor,
}) => {
  const owner = await actor('upload-scope');
  const image = await owner.content.uploadImage({ isPublic: true });
  const account = unique('upload-expiry');
  await provisionUser(account);
  const page = await signIn(account);
  const uploadPage = new UploadPage(page);
  const chunks = await hold(chunk, 'PUT', { page });
  const cancelled: string[] = [];
  page.on('requestfailed', (request) => cancelled.push(request.url()));
  await uploadPage.goto();
  await uploadPage.uploadSingleImage();
  const pending = (await chunks.started).request().url();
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
  const logout = await page.request.post('/profile/logout', {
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
  chunks.release();
  await expect.poll(() => cancelled).toContain(pending);
});
