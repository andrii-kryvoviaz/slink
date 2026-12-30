import { type Page, type Response } from '@playwright/test';

export const INIT_URL = /\/api\/upload\/chunked$/;
export const CHUNK_URL = /\/api\/upload\/chunked\/[^/]+\/\d+$/;

export const isChunkedUploadCompletionResponse = (
  response: Response,
): boolean => {
  const request = response.request();

  return (
    CHUNK_URL.test(request.url()) &&
    request.method() === 'PUT' &&
    request.headers()['x-upload-complete'] === 'true'
  );
};

export async function mockInitSuccess(
  page: Page,
  chunkSize: number,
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
          chunkSize,
        },
      }),
    });
  });
}
