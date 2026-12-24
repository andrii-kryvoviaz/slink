import { type Page, expect } from '@playwright/test';
import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { once } from 'node:events';
import { type IncomingMessage, request } from 'node:http';
import { setTimeout as sleep } from 'node:timers/promises';

import { container } from './container';
import { resolveBaseURL } from './session';
import { COMPOSE_PROJECT, slink } from './slink';

const timing = { renewal: 3000 } as const;
const writer = `
  $db = new PDO('sqlite:' . $argv[1]);
  $db->exec('BEGIN IMMEDIATE');
  echo 'held';
  $db->exec(stream_get_contents(STDIN));
  $db->exec('COMMIT');
`;

export async function sessionId(page: Page) {
  const cookies = await page.context().cookies();

  return cookies.find(({ name }) => name === 'sessionId')?.value;
}

function stored(id: string) {
  return JSON.parse(container('redis-cli', 'get', `session:${id}`) || 'null');
}

export function expireToken(id: string) {
  const session = stored(id);
  session.data.accessToken = 'expired';
  container(
    'redis-cli',
    'set',
    `session:${id}`,
    JSON.stringify(session),
    'KEEPTTL',
  );
}

export function renewed(id: string) {
  const session = stored(id);

  return session !== null && session.data.accessToken !== 'expired';
}

export function owner(id: string): string {
  return stored(id).data.user.id;
}

export function refreshTokens(user: string) {
  const [count] = slink(
    'dbal:run-sql',
    `SELECT COUNT(*) FROM refresh_token WHERE user_uuid = '${user}'`,
  ).match(/^\s*\d+\s*$/m)!;

  return Number(count);
}

export async function sendSlowly(
  page: Page,
  method: string,
  path: string,
  body: Buffer,
  headers: Record<string, string>,
) {
  const { origin } = new URL(resolveBaseURL());
  const sent = Math.ceil(body.length * 0.6);
  const cookies = await page.context().cookies();

  const outgoing = request(`${origin}${path}`, {
    method,
    headers: {
      origin,
      cookie: cookies.map(({ name, value }) => `${name}=${value}`).join('; '),
      'content-length': body.length,
      ...headers,
    },
  });
  const answered = once(outgoing, 'response');
  answered.catch(() => {});
  await new Promise((flushed) =>
    outgoing.write(body.subarray(0, sent), flushed),
  );

  return {
    cancel: () => outgoing.destroy(),
    finish: async () => {
      outgoing.end(body.subarray(sent));
      const [response] = (await answered) as [IncomingMessage];
      response.resume();

      return response;
    },
  };
}

export async function prepareUpload(page: Page) {
  const body = Buffer.alloc(1_000_000);
  const init = await page.request.post('/api/upload/chunked', {
    data: {
      fileName: 'late.png',
      totalSize: body.length,
      mimeType: 'image/png',
    },
  });
  const { data } = await init.json();

  return () =>
    sendSlowly(page, 'PUT', `/api/upload/chunked/${data.uploadId}/0`, body, {
      'content-type': 'application/octet-stream',
      'x-upload-token': data.token,
    });
}

export async function renewSlowly(page: Page, id: string) {
  const upload = await prepareUpload(page);
  expireToken(id);

  const running = await upload();
  await expect.poll(() => renewed(id)).toBe(true);

  return running;
}

async function attach(ready: string, ...command: string[]) {
  const child = spawn(
    'docker',
    [
      ...['compose', '-p', COMPOSE_PROJECT, 'exec', '-T', '-u', 'www-data'],
      ...['slink', ...command],
    ],
    { stdio: ['pipe', 'pipe', 'inherit'] },
  );
  const closed = once(child, 'close');
  let output = '';
  child.stdout.on('data', (chunk) => (output += chunk));
  await expect.poll(() => output).toContain(ready);

  return {
    output: () => output,
    close: async (input = '') => {
      child.stdin.end(input);
      await closed;
    },
  };
}

function holdWrites() {
  const [database] = slink(
    'dbal:run-sql',
    'SELECT file FROM pragma_database_list',
  ).match(/\/\S+/)!;

  return attach('held', 'php', '-r', writer, '--', database);
}

async function watchRenewals(id: string) {
  const monitor = await attach(
    'OK',
    ...['sh', '-c', 'redis-cli monitor & cat; kill $!'],
  );

  return async () => {
    const marker = randomUUID();
    container('redis-cli', 'echo', marker);
    await expect.poll(() => monitor.output()).toContain(marker);
    await monitor.close();

    return monitor
      .output()
      .split('\n')
      .filter((line) => line.includes(`"SET" "session:${id}"`))
      .filter((line) => !line.includes('expired')).length;
  };
}

export function revocation(id: string) {
  return `DELETE FROM refresh_token WHERE user_uuid = '${owner(id)}'`;
}

export async function duringSlowRenewal<T>(
  id: string,
  act: () => Promise<T>,
  change = '',
) {
  const writes = await holdWrites();
  expireToken(id);
  const renewals = await watchRenewals(id);

  const release = async () => {
    try {
      await sleep(timing.renewal);
      expect(renewed(id), 'the renewal is still held').toBe(false);
    } finally {
      await writes.close(change);
    }
  };
  const started = Date.now();
  const measure = async () => {
    const result = await act();
    return { result, took: Date.now() - started };
  };
  const [{ result, took }] = await Promise.all([measure(), release()]);
  expect(took, 'waited for the renewal').toBeGreaterThanOrEqual(timing.renewal);

  return { result, renewals };
}
