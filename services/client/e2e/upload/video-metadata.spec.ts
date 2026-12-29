import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniqueVideo } from '@e2e/helpers/uniqueVideo';

const sample = 'sample.webm';

test(
  'lists and answers an uploaded video with its probed metadata',
  { tag: '@sc-1022' },
  async ({ api }) => {
    const { buffer, name, type } = createUniqueVideo(sample);
    const id = await api.content.uploadImage({
      file: new Blob([Uint8Array.from(buffer)], { type }),
      fileName: name,
    });

    const detail = await api.content.getMedia(id);
    const listed = (await api.content.listMedia()).find(
      (medium) => medium.id === id,
    );

    for (const medium of [detail, listed]) {
      expect(medium).toMatchObject({
        type: 'video',
        media: { mimeType: 'video/webm', width: 32, height: 32 },
      });
      expect(medium?.media.duration).toBeCloseTo(75.4, 1);
    }
  },
);
