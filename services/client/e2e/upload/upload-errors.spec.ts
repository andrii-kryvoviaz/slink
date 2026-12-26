import { expect, test } from '../fixtures/auth.fixture';

test.describe('Upload errors', () => {
  test('rejects a non-image file and does not start an upload', async ({
    uploadPage,
    page,
  }) => {
    let uploadRequested = false;
    page.on('request', (request) => {
      if (
        request.url().endsWith('/api/upload/chunked') &&
        request.method() === 'POST'
      ) {
        uploadRequested = true;
      }
    });

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadNonImageFile();

    await expect(await uploadPage.waitForToast()).toContainText(
      'Unsupported file format',
    );
    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.multiUploadHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
    await expect(page).toHaveURL(/\/upload/);
    expect(uploadRequested).toBe(false);
  });

  test('shows an error toast when the server rejects an unrecognized mime type', async ({
    uploadPage,
    page,
  }) => {
    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await expect(async () => {
      const requestPromise = page.waitForRequest(
        (request) =>
          request.url().endsWith('/api/upload/chunked') &&
          request.method() === 'POST',
        { timeout: 1500 },
      );
      await uploadPage.fileInput.evaluate((input: HTMLInputElement) => {
        const file = new File(['icns-like binary payload'], 'chatflow.icns', {
          type: '',
        });
        const dataTransfer = new DataTransfer();
        dataTransfer.items.add(file);
        input.files = dataTransfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
      await requestPromise;
    }).toPass({ timeout: 15000 });

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText(/not supported/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
  });

  test('shows why the server rejects a file whose content is not an image', async ({
    uploadPage,
  }) => {
    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    const completion = await uploadPage.uploadBuffer({
      name: `e2e-${Date.now()}.png`,
      mimeType: 'image/png',
      buffer: Buffer.from('this is definitely not an image'),
    });

    expect(completion.status()).toBe(422);
    const { error }: { error: { violations: Array<{ property: string }> } } =
      await completion.json();
    expect(error.violations.map(({ property }) => property)).toEqual(['file']);

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText('"text/plain" is not supported');
    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
  });

  for (const field of ['file', 'image'] as const) {
    test(`refuses a disallowed format sent in the ${field} field`, async ({
      api,
    }) => {
      const upload = api.content.uploadImage({
        field,
        file: new Blob(['this is definitely not an image']),
        fileName: 'note.png',
      });

      await expect(upload).rejects.toThrow(/failed: 422 .*"property":"file"/);
    });
  }
});
