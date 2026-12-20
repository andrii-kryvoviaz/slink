import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { beforeMount, initial } from '@e2e/helpers/ssr';
import { createUniquePng } from '@e2e/helpers/uniqueImage';

test('following another upload target link replaces the selected collection without reloading the application', async ({
  page,
  api,
  uploadPage,
}) => {
  const first = { name: `Initial target ${crypto.randomUUID()}`, id: '' };
  const second = { name: `Next target ${crypto.randomUUID()}`, id: '' };
  first.id = await api.content.createCollection({ name: first.name });
  second.id = await api.content.createCollection({ name: second.name });
  await page.goto(`/upload?collection=${first.id}`);
  await expect(page.getByText(first.name, { exact: true })).toBeVisible();
  await expect(page).toHaveURL(/\/upload$/);
  const header = await page.locator('header').first().elementHandle();
  await page.evaluate((id) => {
    const link = document.createElement('a');
    link.href = `/upload?collection=${id}`;
    link.textContent = 'Switch upload collection';
    document.body.append(link);
  }, second.id);
  await page
    .getByRole('link', { name: 'Switch upload collection', exact: true })
    .press('Enter');
  await expect(page.getByText(second.name, { exact: true })).toBeVisible();
  await page
    .getByRole('link', { name: 'Switch upload collection', exact: true })
    .evaluate((link) => link.remove());
  await expect(page.getByText(first.name, { exact: true })).toHaveCount(0);
  await expect(page).toHaveURL(/\/upload$/);
  expect(await header!.evaluate((element) => element.isConnected)).toBe(true);
  await uploadPage.uploadSingleImage();
  await expect(page).toHaveURL(new RegExp(`/collection/${second.id}$`));
  await expect
    .poll(async () => (await api.content.getCollectionItems(second.id)).length)
    .toBe(1);
  expect(await api.content.getCollectionItems(first.id)).toEqual([]);
});

test('concurrent upload server renders keep each account collection target separate', async ({
  browser,
}) => {
  const sessions = await Promise.all(
    ['first', 'second'].map(async (label) => {
      const account = unique(`upload-${label}`);
      const api = await provisionUser(account);
      const name = `Upload target ${crypto.randomUUID()}`;
      const id = await api.content.createCollection({ name });
      return { name, id, context: await signInContext(browser, account) };
    }),
  );
  try {
    await Promise.all(
      sessions.map(async (session) => {
        const page = await session.context.newPage();
        await beforeMount(
          page,
          `/upload?collection=${session.id}`,
          async () => {
            await expect(
              page.getByText(session.name, { exact: true }),
            ).toBeVisible();
            for (const other of sessions) {
              if (other !== session)
                await expect(
                  page.getByText(other.name, { exact: true }),
                ).toHaveCount(0);
            }
          },
        );
      }),
    );
  } finally {
    await Promise.all(sessions.map(({ context }) => context.close()));
  }
});

test('a direct collection upload renders its target and preserves other URL parts', async ({
  page,
  api,
  uploadPage,
}) => {
  const name = `Upload target ${crypto.randomUUID()}`;
  const id = await api.content.createCollection({ name });
  const html = await initial(
    page,
    `/upload?collection=${id}&source=collection#selection`,
  );
  expect(html).toContain(name);
  await expect(page.getByText(name, { exact: true })).toBeVisible();
  await expect(page).toHaveURL(/\/upload\?source=collection#selection$/);

  await uploadPage.uploadSingleImage();
  await expect(page).toHaveURL(new RegExp(`/collection/${id}$`));
  await expect
    .poll(async () => (await api.content.getCollectionItems(id)).length)
    .toBe(1);
});

test('an unavailable upload target explains why uploading is blocked', async ({
  page,
  uploadPage,
}) => {
  const response = await page.goto(`/upload?collection=${crypto.randomUUID()}`);
  expect(response?.ok()).toBe(true);
  await expect(
    page.getByText('This collection is unavailable.', { exact: true }),
  ).toBeVisible();
  await expect(uploadPage.dropzone).toHaveAttribute('aria-disabled', 'true');
});

test('retrying a failed target upload resumes its session and retains its collection', async ({
  page,
  uploadPage,
  api,
}) => {
  const name = `Retry target ${crypto.randomUUID()}`;
  const id = await api.content.createCollection({ name });
  const chunk = /\/api\/upload\/chunked\/[^/]+\/\d+/;
  let session = '';
  const options: unknown[] = [];
  page.on('request', (request) => {
    if (
      request.method() === 'POST' &&
      request.url().endsWith('/api/upload/chunked')
    )
      options.push(request.postDataJSON());
  });
  await page.route(
    chunk,
    async (route) => {
      if (route.request().method() !== 'PUT') return route.fallback();
      const url = new URL(route.request().url());
      session = url.pathname.slice(0, url.pathname.lastIndexOf('/'));
      await route.fulfill({
        status: 503,
        json: { error: { message: 'Please retry this upload.' } },
      });
    },
    { times: 1 },
  );
  await page.goto(`/upload?collection=${id}`);
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  await expect(page.getByText(name, { exact: true })).toBeVisible();
  await expect(page).toHaveURL(/\/upload$/);
  await uploadPage.uploadFilesExpectingRequest(
    Array.from({ length: 2 }, () => ({
      ...createUniquePng(),
      mimeType: 'image/png',
    })),
  );
  await expect(uploadPage.retryFailedButton).toBeVisible();
  expect(options).toEqual([
    expect.objectContaining({ collectionIds: [id] }),
    expect.objectContaining({ collectionIds: [id] }),
  ]);
  const restarted: string[] = [];
  page.on('request', (request) => {
    if (
      request.method() === 'POST' &&
      request.url().endsWith('/api/upload/chunked')
    )
      restarted.push(request.url());
  });
  const resumed = page.waitForRequest(
    (request) =>
      request.method() === 'GET' && new URL(request.url()).pathname === session,
  );
  await uploadPage.retryFailedButton.click();
  await resumed;
  await expect(uploadPage.uploadMoreButton).toBeVisible();
  await expect
    .poll(async () => (await api.content.getCollectionItems(id)).length)
    .toBe(2);
  expect(restarted).toEqual([]);
});
