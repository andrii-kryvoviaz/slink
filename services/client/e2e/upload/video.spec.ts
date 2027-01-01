import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import {
  CHUNK_URL,
  INIT_URL,
  isChunkedUploadCompletionResponse,
} from '@e2e/helpers/chunkedUpload';
import { expectTile } from '@e2e/helpers/poster';
import { provisionUser } from '@e2e/helpers/provisioning';
import type { Sample } from '@e2e/helpers/sample';
import { live } from '@e2e/helpers/ssr';
import { createUniqueVideo } from '@e2e/helpers/uniqueVideo';
import { HistoryPage } from '@e2e/pages/HistoryPage';
import { UploadPage } from '@e2e/pages/UploadPage';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Request } from '@playwright/test';
import { randomBytes } from 'crypto';

const limits = { padding: 3 * 1024 * 1024, head: 32, garbage: 4096 } as const;
const timing = { batch: 30_000 } as const;

const videos = {
  webm: { file: 'sample.webm', duration: '1:15' },
  mp4: { file: 'sample.mp4', duration: '0:02' },
  mov: { file: 'quicktime.mov', duration: '0:02' },
  m4v: { file: 'clip.m4v', duration: '0:02' },
  mkv: { file: 'clip.mkv', duration: '0:02' },
} as const;

const initiates = (request: Request) =>
  INIT_URL.test(request.url()) && request.method() === 'POST';

function upload(fixture: Sample) {
  const { buffer, name, type } = createUniqueVideo(fixture);

  return { name, mimeType: type, buffer };
}

function voidElement(size: number): Buffer {
  const header = Buffer.alloc(9);
  header.set([0xec, 0x01]);
  header.writeUIntBE(size, 3, 6);

  return Buffer.concat([header, randomBytes(size)]);
}

async function expectVideoTile(
  history: HistoryPage,
  id: string,
  duration: string,
) {
  const tile = history.cardFor(id);
  const poster = tile.locator(`img[src*="${id}"]`).first();

  await expect(poster).toBeVisible();
  await expectTile(tile, poster, id, duration);
}

test.describe('Video upload', { tag: '@sc-1697' }, () => {
  test('a WebM larger than one chunk uploads and shows as a video tile', async ({
    signIn,
  }) => {
    const account = unique('owner');
    const api = await provisionUser(account);
    const page = await signIn(account);
    const uploads = new UploadPage(page);
    const history = new HistoryPage(page);
    const chunks: string[] = [];
    page.on('request', (request) => {
      if (CHUNK_URL.test(request.url()) && request.method() === 'PUT') {
        chunks.push(request.url());
      }
    });
    const video = upload(videos.webm.file);

    await uploads.goto();
    const completion = await uploads.uploadBuffer({
      ...video,
      buffer: Buffer.concat([video.buffer, voidElement(limits.padding)]),
    });

    expect(completion.ok()).toBe(true);
    const payload: { id?: string; data?: { id?: string } } =
      await completion.json();
    const id = payload.id ?? payload.data?.id;
    expect(id).toEqual(expect.any(String));
    expect(chunks.length).toBeGreaterThan(1);
    await expect(page).toHaveURL(new RegExp(`/info/${id}`));
    await api.content.awaitPoster(id!);
    await page.reload();
    const { poster } = new VideoPlayer(page, id!);
    await expect(poster).toBeVisible();
    await expect(poster).not.toHaveJSProperty('naturalWidth', 0);

    await history.useGridView();
    await history.goto();
    await expectVideoTile(history, id!, videos.webm.duration);
  });

  test('an MP4 and a MOV appear as video tiles in History', async ({
    signIn,
  }) => {
    const account = unique('owner');
    const api = await provisionUser(account);
    const page = await signIn(account);
    const uploads = new UploadPage(page);
    const history = new HistoryPage(page);

    await uploads.goto();
    await uploads.uploadFilesExpectingRequest([
      upload(videos.mp4.file),
      upload(videos.mov.file),
    ]);
    await expect(page.getByRole('heading', { name: 'Complete' })).toBeVisible({
      timeout: timing.batch,
    });

    const ids = await api.content.listHistoryIds();
    expect(ids).toHaveLength(2);
    for (const id of ids) {
      await api.content.awaitPoster(id);
    }
    await history.useGridView();
    await history.goto();
    for (const id of ids) {
      await expectVideoTile(history, id, videos.mp4.duration);
    }
  });

  for (const { video, mimeType, label } of [
    { video: videos.m4v, mimeType: 'video/mp4', label: 'MP4' },
    { video: videos.mkv, mimeType: 'video/x-matroska', label: 'MKV' },
  ]) {
    test(`${video.file} is stored as ${mimeType} and appears as a video tile in History`, async ({
      signIn,
    }) => {
      const account = unique('owner');
      const api = await provisionUser(account);
      const page = await signIn(account);
      const uploads = new UploadPage(page);
      const history = new HistoryPage(page);

      await uploads.goto();
      const completion = await uploads.uploadBuffer(upload(video.file));

      expect(completion.ok()).toBe(true);
      const [id] = await api.content.listHistoryIds();
      await api.content.awaitPoster(id);
      const { media } = await api.content.getMedia(id);
      expect(media.mimeType).toBe(mimeType);
      await history.useGridView();
      await history.goto();
      await expectVideoTile(history, id, video.duration);
      await expect(page.getByText(label, { exact: true })).toBeVisible();
    });
  }

  test('a .mov without a browser type is sent as video/quicktime', async ({
    uploadPage,
    page,
  }) => {
    const { buffer, name } = createUniqueVideo(videos.mov.file);
    await uploadPage.goto();
    await live(page);

    const initiated = page.waitForRequest(initiates);
    await uploadPage.uploadUntyped({ name, buffer });

    expect((await initiated).postDataJSON()).toMatchObject({
      fileName: name,
      mimeType: 'video/quicktime',
    });
  });

  test('a corrupt video fails on its own and leaves no History item', async ({
    signIn,
  }) => {
    const account = unique('owner');
    const api = await provisionUser(account);
    const page = await signIn(account);
    const uploads = new UploadPage(page);
    const history = new HistoryPage(page);
    const valid = upload(videos.webm.file);
    const source = upload(videos.mp4.file);
    const corrupt = {
      ...source,
      buffer: Buffer.concat([
        source.buffer.subarray(0, limits.head),
        randomBytes(limits.garbage),
      ]),
    };

    await uploads.goto();
    const refused = page.waitForResponse(
      (response) =>
        isChunkedUploadCompletionResponse(response) && !response.ok(),
    );
    await uploads.uploadFilesExpectingRequest([valid, corrupt]);
    const { error }: { error: { violations: { message: string }[] } } = await (
      await refused
    ).json();
    const [reason] = error.violations[0].message.split('<');
    const message = reason.trim();
    expect(message).toBeTruthy();

    await expect(page.getByRole('heading', { name: 'Complete' })).toBeVisible({
      timeout: timing.batch,
    });
    await expect(page.getByText('1 failed', { exact: false })).toBeVisible();
    const row = (own: string, other: string) =>
      page
        .locator('main div')
        .filter({ has: page.getByText(own) })
        .filter({ hasNot: page.getByText(other) })
        .first();
    const failed = row(corrupt.name, valid.name);
    await expect(failed.getByText(message)).toBeVisible();
    const succeeded = row(valid.name, corrupt.name);
    await expect(succeeded).toBeVisible();
    await expect(succeeded).not.toContainText(message);
    const ids = await api.content.listHistoryIds();
    expect(ids).toHaveLength(1);
    await api.content.awaitPoster(ids[0]);
    await history.useGridView();
    await history.goto();
    await expectVideoTile(history, ids[0], videos.webm.duration);
  });

  test('the MP4 and WebM formats are visible before the list is expanded', async ({
    uploadPage,
    page,
  }) => {
    await uploadPage.goto();

    await expect(page.locator('main')).toContainText(
      /jpeg\W*png\W*gif\W*webp\W*mp4\W*webm\W*\+\s*\d+\s*more/i,
      { useInnerText: true },
    );
  });
});
