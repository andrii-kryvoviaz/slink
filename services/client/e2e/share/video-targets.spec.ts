import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { slink } from '@e2e/helpers/slink';
import { answer, visitors } from '@e2e/helpers/visitors';

const fixture = 'sample.webm';

async function publish(api: ApiClient, variant: Record<string, string>) {
  const id = await api.content.uploadVideo(fixture);
  const share = await api.shares.createImageShare(id, variant);
  await api.shares.publishShare(share.shareId);
  const code = api.shares.getShortCode(share);
  expect(share.shareUrl).toContain(`/v/${code}`);

  return { id, share, page: `/v/${code}` };
}

test.describe(
  'Video short code targets',
  { tag: ['@anonymous', '@sc-1694'] },
  () => {
    test('keeps a guest off the file of a video whose details are refused', async ({
      request,
      api,
    }) => {
      const { id, share, page } = await publish(api, {
        format: 'webp',
        width: '100',
      });
      slink(
        'dbal:run-sql',
        `UPDATE share SET target_url = REPLACE(target_url, '${id}.webp', '${id}.webm') WHERE uuid = '${share.shareId}'`,
      );

      for (const [visitor, headers] of Object.entries(visitors)) {
        const { status, location } = await answer(request, page, headers);
        const target = URL.parse(location ?? '');

        expect([status, target?.pathname], visitor).toEqual([
          302,
          '/image/unavailable',
        ]);
      }
    });

    test('leads the code of a poster to the image and keeps its query', async ({
      request,
      api,
    }) => {
      const { id, page } = await publish(api, {
        format: 'webp',
        width: '100',
      });

      for (const [visitor, headers] of Object.entries(visitors)) {
        const { status, location } = await answer(request, page, headers);
        const target = URL.parse(location ?? '');

        expect(status, visitor).toBe(302);
        expect(target?.pathname, visitor).toBe(`/media/${id}.webp`);
        expect(target?.searchParams.get('width'), visitor).toBe('100');
        expect(target?.searchParams.get('s'), visitor).toBeTruthy();

        const image = await request.get(String(target));
        expect(image.status(), visitor).toBe(200);
        expect(image.headers()['content-type'], visitor).toBe('image/webp');
      }
    });
  },
);
