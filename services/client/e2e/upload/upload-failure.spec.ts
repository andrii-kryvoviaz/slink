import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniquePng } from '@e2e/helpers/uniqueImage';

const INIT_URL = /\/api\/upload\/chunked$/;
const CHUNK_URL = /\/api\/upload\/chunked\/[^/]+\/\d+/;

async function mockInitSuccess(
  page: import('@playwright/test').Page,
): Promise<void> {
  await page.route(INIT_URL, async (route) => {
    if (route.request().method() !== 'POST') {
      await route.continue();
      return;
    }

    await route.fulfill({
      status: 201,
      contentType: 'application/json',
      body: JSON.stringify({
        data: {
          uploadId: crypto.randomUUID(),
          token: 'e2e-token',
          chunkSize: 50_000_000,
        },
      }),
    });
  });
}

test.describe('Upload failure feedback', () => {
  test('an upload continues after leaving its page without redirecting the new page', async ({
    uploadPage,
    page,
    api,
  }) => {
    const release = Promise.withResolvers<void>();
    const cancelled: string[] = [];
    page.on('requestfailed', (request) => {
      if (CHUNK_URL.test(request.url()) && request.method() === 'PUT') {
        cancelled.push(request.url());
      }
    });
    await page.route(
      CHUNK_URL,
      async (route) => {
        if (route.request().method() !== 'PUT') return route.fallback();
        await release.promise;
        await route.continue();
      },
      { times: 1 },
    );
    await uploadPage.goto();
    const started = page.waitForRequest(
      (request) => CHUNK_URL.test(request.url()) && request.method() === 'PUT',
    );
    await uploadPage.uploadSingleImage();
    await started;

    try {
      await page.getByRole('link', { name: 'History', exact: true }).click();
      await expect(
        page.getByRole('heading', { name: 'Upload History', exact: true }),
      ).toBeVisible();
      expect(cancelled).toEqual([]);
      const completed = page.waitForResponse(
        (response) =>
          CHUNK_URL.test(response.url()) &&
          response.request().method() === 'PUT',
      );
      release.resolve();
      const response = await completed;
      expect(response.ok()).toBe(true);
      await response.finished();
      const payload: { id?: unknown; data?: { id?: unknown } } =
        await response.json();
      const id = payload.id ?? payload.data?.id;
      if (typeof id !== 'string')
        throw new Error('Expected completed image ID');
      await expect.poll(() => api.content.listHistoryIds()).toContain(id);
      expect((await api.content.getImage(id)).status).toBe(200);
      await expect(page).toHaveURL(/\/history$/);
      await expect(
        page.getByRole('heading', { name: 'Upload History', exact: true }),
      ).toBeVisible();
    } finally {
      release.resolve();
    }
  });

  test('explains a malformed upload session even when the server returns 201', async ({
    uploadPage,
    page,
  }) => {
    await page.route(INIT_URL, (route) =>
      route.fulfill({ status: 201, json: { data: {} } }),
    );

    await uploadPage.goto();
    await uploadPage.uploadSingleImage();

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText('Invalid upload session');
    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.fileInput).toBeAttached();
  });

  test('shows an error toast when the backend rejects a single upload', async ({
    uploadPage,
    page,
  }) => {
    await page.route(/\/api\/upload\/chunked$/, async (route) => {
      await route.fulfill({
        status: 413,
        contentType: 'application/json',
        body: JSON.stringify({
          error: { message: 'File too large. Please choose a smaller file.' },
        }),
      });
    });

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadSingleImage();

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText(/too large/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
    await expect(uploadPage.fileInput).toBeAttached();
  });

  test('single upload shows server-error message when a chunk fails', async ({
    uploadPage,
    page,
  }) => {
    await mockInitSuccess(page);

    await page.route(CHUNK_URL, async (route) => {
      if (route.request().method() !== 'PUT') {
        await route.continue();
        return;
      }

      await route.fulfill({
        status: 500,
        contentType: 'application/json',
        body: JSON.stringify({ error: { message: 'Internal Server Error' } }),
      });
    });

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadSingleImage();

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText(/internal server error/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
    await expect(uploadPage.fileInput).toBeAttached();
  });

  test('single upload shows connection-interrupted message on network abort', async ({
    uploadPage,
    page,
  }) => {
    await mockInitSuccess(page);

    await page.route(CHUNK_URL, async (route) => {
      if (route.request().method() !== 'PUT') {
        await route.continue();
        return;
      }

      await route.abort('connectionreset');
    });

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadSingleImage();

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText(/connection interrupted/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
  });

  test('single upload shows session-expired message on 410', async ({
    uploadPage,
    page,
  }) => {
    await mockInitSuccess(page);

    await page.route(CHUNK_URL, async (route) => {
      if (route.request().method() !== 'PUT') {
        await route.continue();
        return;
      }

      await route.fulfill({
        status: 410,
        contentType: 'application/json',
        body: JSON.stringify({ error: { message: 'Gone' } }),
      });
    });

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadSingleImage();

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText(/session expired/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
  });

  test('single upload shows timed-out message when the chunk request hangs', async ({
    uploadPage,
    page,
  }) => {
    await page.clock.install();
    await mockInitSuccess(page);

    await page.route(CHUNK_URL, async (route) => {
      if (route.request().method() !== 'PUT') {
        await route.continue();
        return;
      }

      await new Promise(() => {});
    });

    await uploadPage.goto();
    await uploadPage.uploadSingleImage();

    await page.waitForRequest(
      (request) => CHUNK_URL.test(request.url()) && request.method() === 'PUT',
    );

    await page.clock.runFor(31_000);

    await expect(uploadPage.getToast()).toContainText(/timed out/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
  });

  test('requires an image ID before accepting upload completion', async ({
    uploadPage,
    page,
  }) => {
    const files = [createUniquePng(), createUniquePng()];
    let session = '';
    await page.route(
      CHUNK_URL,
      async (route) => {
        expect(route.request().headers()['x-upload-complete']).toBe('true');
        const { pathname } = new URL(route.request().url());
        session = pathname.slice(0, pathname.lastIndexOf('/'));
        const response = await route.fetch();
        expect(response.ok()).toBe(true);
        await route.fulfill({ response, json: { data: { index: 0 } } });
      },
      { times: 1 },
    );

    await uploadPage.goto();
    await uploadPage.uploadFilesExpectingRequest(
      files.map(({ name, buffer }) => ({
        name,
        buffer,
        mimeType: 'image/png',
      })),
    );
    const failed = page.getByText('1 failed', { exact: false });
    await expect(failed).toBeVisible();
    await expect(uploadPage.retryFailedButton).toBeVisible();
    const requests: { method: string; path: string }[] = [];
    page.on('request', (request) => {
      const { pathname } = new URL(request.url());
      if (pathname.startsWith('/api/upload/chunked')) {
        requests.push({ method: request.method(), path: pathname });
      }
    });
    await uploadPage.retryFailedButton.click();
    await expect(uploadPage.retryFailedButton).toBeHidden();
    await expect(
      page.getByRole('button', { name: 'Upload more' }),
    ).toBeVisible();
    await expect(failed).toBeHidden();
    expect(requests).toEqual([{ method: 'GET', path: session }]);
  });

  test('batch upload recovers after retrying a failed file', async ({
    uploadPage,
    page,
  }) => {
    const failing = createUniquePng();
    const succeeding = createUniquePng();

    await page.route(/\/api\/upload\/chunked$/, async (route) => {
      const body = route.request().postDataJSON() as { fileName?: string };
      if (body?.fileName === failing.name) {
        await route.fulfill({
          status: 500,
          contentType: 'application/json',
          body: JSON.stringify({ error: { message: 'Internal Server Error' } }),
        });
        return;
      }
      await route.continue();
    });

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadFilesExpectingRequest([
      { name: failing.name, mimeType: 'image/png', buffer: failing.buffer },
      {
        name: succeeding.name,
        mimeType: 'image/png',
        buffer: succeeding.buffer,
      },
    ]);

    await expect(page.getByRole('heading', { name: 'Complete' })).toBeVisible({
      timeout: 30000,
    });
    await expect(page.getByText('1 failed', { exact: false })).toBeVisible();

    const failedRow = page.locator('p').filter({ hasText: failing.name });
    await expect(failedRow).toBeVisible();
    await expect(
      page.getByText(
        /internal server error|connection interrupted|upload failed/i,
      ),
    ).toBeVisible();

    await page.unroute(/\/api\/upload\/chunked$/);

    await page.getByRole('button', { name: 'Retry Failed' }).click();

    await expect(page.getByRole('button', { name: 'Retry Failed' })).toBeHidden(
      { timeout: 30000 },
    );
    await expect(page.getByRole('button', { name: 'Upload more' })).toBeVisible(
      {
        timeout: 30000,
      },
    );
    await expect(page.getByText('1 failed', { exact: false })).toBeHidden();
  });
});
