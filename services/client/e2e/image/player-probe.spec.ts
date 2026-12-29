import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

const views = async (api: ApiClient, imageId: string): Promise<number> => {
  const { data } = await api.content.getImage(imageId);

  return (data as { views: number }).views;
};

test.describe('Player probe', { tag: '@sc-1690' }, () => {
  test('counts one view for the first two bytes followed by the whole file', async ({
    api,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const { fileName } = await api.content.getImageDetail(imageId);
    const url = `${API_URL}/api/media/public/${fileName}`;
    const ask = async (range: string) => {
      const response = await fetch(url, { headers: { Range: range } });
      const body = await response.arrayBuffer();

      return { status: response.status, length: body.byteLength };
    };

    expect(await ask('bytes=0-1')).toEqual({ status: 206, length: 2 });
    expect(await views(api, imageId), 'after the probe').toBe(0);

    const played = await ask('bytes=0-');

    expect(played.status).toBe(206);
    expect(played.length).toBeGreaterThan(2);
    expect(await views(api, imageId), 'after playing').toBe(1);
  });
});
