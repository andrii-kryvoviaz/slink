import { execFileSync } from 'child_process';

import { expect, test } from '../fixtures/auth.fixture';
import {
  SseRecorder,
  isAdded,
  isRemoved,
  mentions,
} from '../helpers/SseRecorder';
import { topic as TOPIC } from '../helpers/explore';
import { COMPOSE_PROJECT } from '../helpers/slink';

const WORKER = '/run/service/feed';

function inContainer(...args: string[]): string {
  return execFileSync(
    'docker',
    ['compose', '-p', COMPOSE_PROJECT, 'exec', '-T', 'slink', ...args],
    { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] },
  ).trim();
}

function workerPid(): number {
  return Number(inContainer('s6-svstat', '-o', 'pid', WORKER));
}

test.describe('Bundled public feed worker', { tag: '@serial' }, () => {
  test('automatically restarts after an abrupt exit and delivers public uploads', async ({
    page,
    actor,
    explorePage,
  }) => {
    const owner = await actor('worker-crash');
    await explorePage.open();
    const sse = new SseRecorder(page);
    await sse.subscribe(TOPIC);

    const originalPid = workerPid();
    expect(originalPid).toBeGreaterThan(0);
    inContainer('s6-svc', '-k', WORKER);

    await expect
      .poll(() => {
        const pid = workerPid();
        return pid > 0 && pid !== originalPid;
      })
      .toBe(true);

    const imageId = await owner.content.uploadImage({ isPublic: true });
    await sse.waitForEvent(TOPIC, isAdded(imageId));
  });

  test('recovers committed changes after downtime without publishing private or deleted metadata', async ({
    page,
    actor,
    explorePage,
  }) => {
    const owner = await actor('worker-backlog');
    await explorePage.open();
    const sse = new SseRecorder(page);
    await sse.subscribe(TOPIC);
    inContainer('s6-svc', '-d', WORKER);

    try {
      await expect.poll(workerPid).toBe(-1);
      const privateId = await owner.content.uploadImage({ isPublic: true });
      await owner.content.setMediaVisibility([privateId], false);
      const deletedId = await owner.content.uploadImage({ isPublic: true });
      await owner.content.deleteImage(deletedId);
      const publicId = await owner.content.uploadImage({ isPublic: true });
      const description = `Recovered current description ${Date.now()}`;
      await owner.content.updateImage(publicId, { description });

      inContainer('s6-svc', '-u', WORKER);

      for (const imageId of [privateId, deletedId]) {
        await sse.waitForEvent(TOPIC, isRemoved(imageId));
      }
      const recovered = await sse.waitForEvent(TOPIC, isAdded(publicId));
      expect(recovered.resource.description).toBe(description);
      expect(
        (await sse.events(TOPIC))
          .filter(mentions(privateId, deletedId))
          .filter(({ event }) => event !== 'resource_removed'),
      ).toEqual([]);
    } finally {
      inContainer('s6-svc', '-u', WORKER);
    }
  });
});
