import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniqueVideo } from '@e2e/helpers/uniqueVideo';

const clip = 'clip.mp4';

const limits = { header: 8, padding: 3 * 1024 * 1024 } as const;

function freeBox(size: number): Buffer {
  const box = Buffer.alloc(limits.header + size);
  box.writeUInt32BE(box.length, 0);
  box.write('free', 4, 'ascii');

  return box;
}

test(
  'a video sent from the upload page in several chunks is stored',
  { tag: '@sc-1023' },
  async ({ page, api, uploadPage }) => {
    const chunks: string[] = [];
    page.on('request', (request) => {
      if (
        /\/api\/upload\/chunked\/[^/]+\/\d+$/.test(request.url()) &&
        request.method() === 'PUT'
      ) {
        chunks.push(request.url());
      }
    });

    const { buffer, name, type } = createUniqueVideo(clip);

    await uploadPage.goto();
    const completion = await uploadPage.uploadBuffer({
      name,
      mimeType: type,
      buffer: Buffer.concat([buffer, freeBox(limits.padding)]),
    });

    expect(completion.ok()).toBe(true);
    expect(chunks.length).toBeGreaterThan(1);
    const {
      data: { id },
    }: { data: { id: string } } = await completion.json();
    const { status, data } = await api.content.getMediaResponse(id);
    expect(status).toBe(200);
    expect(data).toMatchObject({
      id,
      type: 'video',
      media: { mimeType: 'video/mp4', width: 320, height: 180 },
    });
  },
);
