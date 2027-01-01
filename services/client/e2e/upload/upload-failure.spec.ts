import { expect, test } from '@e2e/fixtures/auth.fixture';
import {
  CHUNK_URL,
  INIT_URL,
  mockInitSuccess,
} from '@e2e/helpers/chunkedUpload';
import { createUniquePng } from '@e2e/helpers/uniqueImage';
import type { Page, Route } from '@playwright/test';

const limits = { small: 2 * 1024 * 1024, largest: 25 * 1024 * 1024 } as const;
const timing = {
  answer: 60_000,
  margin: 5_000,
  past: 6_000,
} as const;

function createFile(size: number): {
  name: string;
  mimeType: string;
  buffer: Buffer;
} {
  const { buffer, name } = createUniquePng();
  const padding = Buffer.alloc(size - buffer.length);

  return {
    name,
    mimeType: 'image/png',
    buffer: Buffer.concat([buffer, padding]),
  };
}

function watchAbandonedChunks(page: Page): string[] {
  const abandoned: string[] = [];
  page.on('requestfailed', (request) => {
    if (CHUNK_URL.test(request.url()) && request.method() === 'PUT') {
      abandoned.push(request.url());
    }
  });

  return abandoned;
}

test.describe('Upload failure feedback', () => {
  test('an upload continues after leaving its page without redirecting the new page', async ({
    hold,
    uploadPage,
    page,
    api,
  }) => {
    const chunk = await hold(CHUNK_URL, 'PUT');
    const cancelled: string[] = [];
    page.on('requestfailed', (request) => {
      if (CHUNK_URL.test(request.url()) && request.method() === 'PUT') {
        cancelled.push(request.url());
      }
    });
    await uploadPage.goto();
    await uploadPage.uploadSingleImage();
    await chunk.started;

    await page.getByRole('link', { name: 'History', exact: true }).click();
    await expect(
      page.getByRole('heading', { name: 'Upload History', exact: true }),
    ).toBeVisible();
    expect(cancelled).toEqual([]);
    const completed = page.waitForResponse(
      (response) =>
        CHUNK_URL.test(response.url()) && response.request().method() === 'PUT',
    );
    chunk.release();
    const response = await completed;
    expect(response.ok()).toBe(true);
    await response.finished();
    const payload: { id?: unknown; data?: { id?: unknown } } =
      await response.json();
    const id = payload.id ?? payload.data?.id;
    if (typeof id !== 'string') throw new Error('Expected completed image ID');
    await expect.poll(() => api.content.listHistoryIds()).toContain(id);
    expect((await api.content.getMediaResponse(id)).status).toBe(200);
    await expect(page).toHaveURL(/\/history$/);
    await expect(
      page.getByRole('heading', { name: 'Upload History', exact: true }),
    ).toBeVisible();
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

  const failures: {
    reason: string;
    url: RegExp;
    answer: (route: Route) => Promise<void>;
    message: RegExp;
  }[] = [
    {
      reason: 'the backend rejects the file',
      url: INIT_URL,
      answer: (route) =>
        route.fulfill({
          status: 413,
          json: { error: { message: 'Too large' } },
        }),
      message: /too large/i,
    },
    {
      reason: 'a chunk fails',
      url: CHUNK_URL,
      answer: (route) =>
        route.fulfill({
          status: 500,
          json: { error: { message: 'Internal Server Error' } },
        }),
      message: /internal server error/i,
    },
    {
      reason: 'the connection drops',
      url: CHUNK_URL,
      answer: (route) => route.abort('connectionreset'),
      message: /connection interrupted/i,
    },
    {
      reason: 'the upload session is gone',
      url: CHUNK_URL,
      answer: (route) =>
        route.fulfill({ status: 410, json: { error: { message: 'Gone' } } }),
      message: /session expired/i,
    },
    {
      reason: 'the upload is refused',
      url: CHUNK_URL,
      answer: (route) =>
        route.fulfill({
          status: 403,
          json: { error: { message: 'Access denied' } },
        }),
      message: /do not have permission/i,
    },
  ];

  for (const { reason, url, answer, message } of failures) {
    test(`a single upload reports it when ${reason}`, async ({
      uploadPage,
      page,
    }) => {
      await mockInitSuccess(page, 50_000_000);
      await page.route(url, answer);

      await uploadPage.goto();
      await uploadPage.uploadSingleImage();

      await expect(await uploadPage.waitForToast()).toContainText(message);
      await expect(uploadPage.successHeading).toBeHidden();
      await expect(uploadPage.heading).toBeVisible();
      await expect(uploadPage.fileInput).toBeAttached();
    });
  }

  const hangs: {
    title: string;
    chunk: number;
    last: boolean;
    limit: number;
  }[] = [
    {
      title:
        'single upload shows timed-out message when the chunk request hangs',
      chunk: limits.small,
      last: false,
      limit: 30_000,
    },
    {
      title:
        'single upload shows timed-out message when a 25 MiB chunk hangs for 100 seconds',
      chunk: limits.largest,
      last: false,
      limit: 100_000,
    },
    {
      title:
        'single upload shows timed-out message when the last chunk hangs for 180 seconds',
      chunk: limits.small,
      last: true,
      limit: 180_000,
    },
    {
      title:
        'single upload shows timed-out message when a 25 MiB last chunk hangs for 250 seconds',
      chunk: limits.largest,
      last: true,
      limit: 250_000,
    },
  ];

  for (const { title, chunk: size, last, limit } of hangs) {
    test(title, async ({ hold, uploadPage, page }) => {
      await mockInitSuccess(page, size);
      const abandoned = watchAbandonedChunks(page);
      const chunk = await hold(CHUNK_URL, 'PUT');

      await uploadPage.gotoWithPausedClock(() => uploadPage.goto());
      await uploadPage.uploadFilesExpectingRequest([
        createFile(last ? size : size + 1),
      ]);
      const request = (await chunk.started).request();
      expect(request.headers()['x-upload-complete'] === 'true').toBe(last);

      await page.clock.runFor(limit - timing.margin);
      expect(abandoned).toEqual([]);

      await page.clock.runFor(timing.past);

      await expect(uploadPage.getToast()).toContainText(/timed out/i);

      await expect(uploadPage.successHeading).toBeHidden();
      await expect(uploadPage.heading).toBeVisible();
    });
  }

  const answers: { title: string; chunk: number }[] = [
    {
      title: 'a 25 MiB chunk answered after 60 seconds succeeds',
      chunk: limits.largest,
    },
    {
      title: 'a 2 MiB last chunk answered after 60 seconds succeeds',
      chunk: limits.small,
    },
  ];

  for (const { title, chunk: size } of answers) {
    test(title, async ({ hold, uploadPage, page, api }) => {
      const id = await api.content.uploadImage();
      await mockInitSuccess(page, size);
      const abandoned = watchAbandonedChunks(page);
      const chunk = await hold(CHUNK_URL, 'PUT');

      await uploadPage.gotoWithPausedClock(() => uploadPage.goto());
      await uploadPage.uploadFilesExpectingRequest([createFile(size)]);
      const request = (await chunk.started).request();
      expect(request.headers()).toHaveProperty('x-upload-complete', 'true');

      await page.clock.runFor(timing.answer);
      expect(abandoned).toEqual([]);

      await page.clock.resume();
      chunk.release((route) => route.fulfill({ status: 201, json: { id } }));

      await expect(page).toHaveURL(new RegExp(`/info/${id}$`));
    });
  }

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

  test('a retry starts a new upload after the session expired', async ({
    uploadPage,
    page,
  }) => {
    let session = '';
    const gone = (route: Route) =>
      route.fulfill({ status: 410, json: { error: { message: 'Gone' } } });
    await page.route(
      CHUNK_URL,
      async (route) => {
        const { pathname } = new URL(route.request().url());
        session = pathname.slice(0, pathname.lastIndexOf('/'));
        await gone(route);
      },
      { times: 1 },
    );

    await uploadPage.goto();
    await uploadPage.uploadFilesExpectingRequest(
      [createUniquePng(), createUniquePng()].map(({ name, buffer }) => ({
        name,
        buffer,
        mimeType: 'image/png',
      })),
    );
    const failed = page.getByText('1 failed', { exact: false });
    await expect(failed).toBeVisible();
    await page.route((url) => url.pathname.startsWith(session), gone);

    await uploadPage.retryFailedButton.click();

    await expect(
      page.getByRole('button', { name: 'Upload more' }),
    ).toBeVisible();
    await expect(failed).toBeHidden();
    await expect(uploadPage.retryFailedButton).toBeHidden();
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
