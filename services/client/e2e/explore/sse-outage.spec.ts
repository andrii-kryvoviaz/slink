import { expect, test } from '../fixtures/auth.fixture';
import { SseRecorder } from '../helpers/SseRecorder';
import { container } from '../helpers/container';
import { topic as TOPIC } from '../helpers/explore';

const BACKEND = '/run/service/backend';
const OPEN = 1;

const backendUp = () => container('s6-svstat', '-o', 'up', BACKEND);

test.describe('SSE proxy during an API outage', { tag: '@serial' }, () => {
  test(
    'live updates reconnect once the API is reachable again',
    { tag: '@anonymous' },
    async ({ page, explorePage }) => {
      await explorePage.open();
      const sse = new SseRecorder(page);

      container('s6-svc', '-d', '-k', BACKEND);

      try {
        await expect.poll(backendUp).toBe('false');
        await sse.connect(TOPIC);
        await expect
          .poll(async () => (await sse.connection(TOPIC)).errors)
          .toBeGreaterThan(0);
      } finally {
        container('s6-svc', '-u', BACKEND);
      }

      await expect
        .poll(async () => (await sse.connection(TOPIC)).state, {
          timeout: 20000,
        })
        .toBe(OPEN);
    },
  );
});
