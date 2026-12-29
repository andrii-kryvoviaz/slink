import { expect, test } from '@e2e/fixtures/auth.fixture';
import { type SseEvent, isAdded } from '@e2e/helpers/SseRecorder';
import { topic } from '@e2e/helpers/explore';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

const timing = { delivery: 15000 } as const;

function hub(matches: string[]): URL {
  const url = new URL('/.well-known/mercure', API_URL);

  for (const match of matches) {
    url.searchParams.append('match', match);
  }

  return url;
}

async function grant(viewer: string, requested: string): Promise<string> {
  const url = new URL('/api/sse/token', API_URL);
  url.searchParams.set('topic', requested);

  const response = await fetch(url, {
    headers: { Authorization: `Bearer ${viewer}` },
  });
  expect(response.status).toBe(200);
  const { token }: { token: string } = await response.json();

  return token;
}

async function listen(token: string, matches: string[]) {
  const controller = new AbortController();
  const response = await fetch(hub(matches), {
    headers: { Authorization: `Bearer ${token}` },
    signal: controller.signal,
  });
  expect(response.status).toBe(200);
  let received = '';

  const reading = (async () => {
    const decoder = new TextDecoder();

    try {
      for await (const chunk of response.body!) {
        received += decoder.decode(chunk, { stream: true });
      }
    } catch (error) {
      if (!controller.signal.aborted) {
        throw error;
      }
    }
  })();

  return {
    events: (): SseEvent[] =>
      received
        .split('\n')
        .slice(0, -1)
        .filter((line) => line.startsWith('data:'))
        .map((line) => JSON.parse(line.slice('data:'.length))),
    close: async () => {
      controller.abort();
      await reading;
    },
  };
}

test(
  'the hub refuses explore updates without a token',
  { tag: ['@anonymous', '@sc-1713'] },
  async () => {
    const response = await fetch(hub([topic]));
    await response.body?.cancel();

    expect(response.status).toBe(401);
  },
);

test(
  'the hub sends explore events only to a subscriber granted the explore topic',
  { tag: ['@authenticated', '@sc-1713'] },
  async ({ actor }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: false });
    const comments = `comments/resource/${imageId}`;
    const viewer = await listen(await grant(owner.token, topic), [topic]);
    const commenter = await listen(await grant(owner.token, comments), [
      topic,
      comments,
    ]);

    try {
      await owner.content.setMediaVisibility([imageId], true);
      await expect
        .poll(() => viewer.events().some(isAdded(imageId)), {
          timeout: timing.delivery,
        })
        .toBe(true);

      const content = `After publishing ${Date.now()}`;
      await owner.content.createComment(imageId, content);
      await expect
        .poll(
          () =>
            commenter.events().some((event) => event.comment?.text === content),
          { timeout: timing.delivery },
        )
        .toBe(true);

      expect(commenter.events().filter(isAdded(imageId))).toEqual([]);
    } finally {
      await viewer.close();
      await commenter.close();
    }
  },
);
