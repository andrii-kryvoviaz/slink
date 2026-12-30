import { expect, test } from '@e2e/fixtures/auth.fixture';
import { INIT_URL } from '@e2e/helpers/chunkedUpload';
import { live } from '@e2e/helpers/ssr';
import { createUniqueVideo } from '@e2e/helpers/uniqueVideo';
import { UploadPage } from '@e2e/pages/UploadPage';

const ALLOWED_TYPES = /allowedMimeTypes:\[[^\]]*\]/g;

test.describe('Video intake', { tag: '@sc-1697' }, () => {
  const untyped = [
    { fixture: 'sample.mp4', mimeType: 'video/mp4' },
    { fixture: 'sample.webm', mimeType: 'video/webm' },
  ] as const;

  for (const { fixture, mimeType } of untyped) {
    test(`${fixture} without a browser type is sent as ${mimeType}`, async ({
      uploadPage,
      page,
    }) => {
      const { name, buffer } = createUniqueVideo(fixture);
      await uploadPage.goto();
      await live(page);

      const initiated = page.waitForRequest(
        (request) =>
          INIT_URL.test(request.url()) && request.method() === 'POST',
      );
      await uploadPage.uploadUntyped({ name, buffer });

      expect((await initiated).postDataJSON()).toMatchObject({
        fileName: name,
        mimeType,
      });
    });
  }

  test('the file dialog offers videos when the settings list no types', async ({
    uploadPage,
    page,
  }) => {
    await page.route(
      (url) => url.pathname === UploadPage.URL,
      async (route) => {
        const response = await route.fetch();
        const html = await response.text();
        expect(html).toMatch(ALLOWED_TYPES);
        await route.fulfill({
          response,
          body: html.replace(ALLOWED_TYPES, 'allowedMimeTypes:[]'),
        });
      },
    );

    await uploadPage.goto();
    await live(page);

    await expect(uploadPage.fileInput).toHaveAttribute(
      'accept',
      'image/*,video/*',
    );
  });
});
