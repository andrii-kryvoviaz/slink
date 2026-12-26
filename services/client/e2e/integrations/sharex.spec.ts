import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ShareXConfig } from '@e2e/helpers/api/resources/UsersApi';
import { createUniquePng } from '@e2e/helpers/uniqueImage';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

async function uploadThroughShareX(
  config: ShareXConfig,
): Promise<Record<string, string>> {
  const { buffer, name } = createUniquePng();
  const form = new FormData();
  form.append(
    config.FileFormName,
    new Blob([Uint8Array.from(buffer)], { type: 'image/png' }),
    name,
  );

  const response = await fetch(config.RequestURL, {
    method: config.RequestMethod,
    headers: config.Headers,
    body: form,
  });
  expect(response.status).toBe(201);

  return response.json();
}

function resolveLink(
  template: string,
  upload: Record<string, string>,
  origin: string,
): string {
  const link = template.replace(
    /\{json:([^}]+)\}/g,
    (_, field: string) => upload[field],
  );
  const { pathname, search } = new URL(link);

  return `${origin}${pathname}${search}`;
}

test.describe('ShareX upload', { tag: '@anonymous' }, () => {
  test('opens the full and the thumbnail link and refuses an edited thumbnail', async ({
    page,
    sharePage,
    actor,
    baseURL,
  }) => {
    const owner = await actor('sharex');
    await owner.preferences.updatePreferences({
      'media.externalUploadAutoPublish': true,
    });
    const config = await owner.users.shareXConfig(
      await owner.users.createApiKey('sharex'),
      API_URL,
    );
    const upload = await uploadThroughShareX(config);
    const origin = new URL(baseURL!).origin;

    const full = await page.request.get(
      resolveLink(config.URL, upload, origin),
    );
    expect(full.status()).toBe(200);
    expect(full.headers()['content-type']).toContain('image/png');

    const thumbnail = await page.request.get(
      resolveLink(config.ThumbnailURL, upload, origin),
    );
    expect(thumbnail.status()).toBe(200);
    expect(thumbnail.headers()['content-type']).toContain('image/png');
    const bytes = await thumbnail.body();
    expect(bytes).not.toEqual(await full.body());

    const signed = new URL(thumbnail.url());
    expect(signed.pathname).toBe(`/media/${upload.id}.png`);
    expect(signed.searchParams.get('width')).toBe('300');
    expect(signed.searchParams.get('s')).toBeTruthy();

    const reordered = new URLSearchParams([...signed.searchParams].reverse());
    for (const prefix of ['media', 'image']) {
      const response = await page.request.get(
        `/${prefix}/${upload.id}.png?${reordered}`,
      );
      expect(response.status()).toBe(200);
      expect(await response.body()).toEqual(bytes);
    }

    const unsigned = new URLSearchParams(signed.searchParams);
    unsigned.delete('s');
    const resized = new URLSearchParams(signed.searchParams);
    resized.set('width', '301');

    for (const query of [unsigned, resized]) {
      const refused = await page.request.get(
        `/api/media/${upload.id}.png?${query}`,
      );
      expect(refused.status()).toBe(404);

      await page.goto(`/media/${upload.id}.png?${query}`);
      await sharePage.expectUnavailable();
    }
  });
});
