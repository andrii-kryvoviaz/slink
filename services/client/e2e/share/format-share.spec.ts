import { type Response } from '@playwright/test';
import path from 'path';
import { fileURLToPath } from 'url';

import { expect, test } from '../fixtures/auth.fixture';

const FIXTURES_DIR = path.resolve(
  path.dirname(fileURLToPath(import.meta.url)),
  '../fixtures',
);
const uploads = [
  {
    format: 'GIF',
    file: 'animated.gif',
    type: 'image/gif',
    stored: 'gif',
    extension: /\.gif$/i,
  },
  {
    format: 'HEIC',
    file: 'sample.heic',
    type: 'image/heic',
    stored: 'jpeg',
    extension: /\.jpe?g$/i,
  },
] as const;

async function imageIdFromCompletion(completion: Response): Promise<string> {
  const payload = await completion.json();
  const duplicateId = payload?.error?.violations?.find(
    (violation: { property?: string; data?: { imageId?: string } }) =>
      violation.property === 'duplicate_image',
  )?.data?.imageId;

  return String(payload?.data?.id ?? payload?.id ?? duplicateId);
}

test.describe('Upload to share to manipulation', () => {
  for (const { format, file, type, stored, extension } of uploads) {
    test(`stores and serves an uploaded ${format} as ${stored}`, async ({
      uploadPage,
      page,
      api,
    }) => {
      await uploadPage.goto();
      await expect(uploadPage.heading).toBeVisible();

      const completion = await uploadPage.uploadFixtureFile(
        path.join(FIXTURES_DIR, file),
        type,
      );

      const imageId = await imageIdFromCompletion(completion);
      expect(imageId).toBeTruthy();

      const detail = await api.content.getImageDetail(imageId);
      expect(detail.mimeType).toContain(stored);
      expect(detail.fileName).toMatch(extension);

      const response = await page.request.get(`/image/${detail.fileName}`);
      expect(response.status()).toBe(200);
      expect(response.headers()['content-type']).toContain(`image/${stored}`);
    });
  }
});
