import { execFileSync } from 'child_process';

import { expect, test } from '../fixtures/auth.fixture';
import { COMPOSE_PROJECT } from '../helpers/slink';

const BACKEND = '/run/service/backend';
const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

const limits = { images: 8, rounds: 3 } as const;
const timing = { test: 180_000, health: 30_000 } as const;

type Variant = {
  format: 'webp' | 'avif' | 'jpg' | 'png';
  width: number;
  height?: number;
  crop?: boolean;
};

const variants: readonly Variant[] = [
  { format: 'webp', width: 96, height: 96, crop: true },
  { format: 'avif', width: 160 },
  { format: 'jpg', width: 120, height: 80 },
  { format: 'png', width: 64, height: 64, crop: true },
];

function inContainer(...args: string[]): string {
  return execFileSync(
    'docker',
    ['compose', '-p', COMPOSE_PROJECT, 'exec', '-T', 'slink', ...args],
    { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] },
  ).trim();
}

function backendPid(): number {
  return Number(inContainer('s6-svstat', '-o', 'pid', BACKEND));
}

async function healthy(): Promise<boolean> {
  try {
    const response = await fetch(`${API_URL}/api/health`);
    return response.ok;
  } catch {
    return false;
  }
}

async function restartBackend(): Promise<number> {
  const previous = backendPid();
  inContainer('s6-svc', '-r', BACKEND);

  await expect
    .poll(() => {
      const pid = backendPid();
      return pid > 0 && pid !== previous;
    })
    .toBe(true);
  await expect.poll(healthy, { timeout: timing.health }).toBe(true);

  return backendPid();
}

function params(variant: Variant, round: number): Record<string, string> {
  const query: Record<string, string> = {
    width: String(variant.width + round),
  };

  if (variant.height !== undefined) {
    query.height = String(variant.height + round);
  }

  if (variant.crop) {
    query.crop = 'true';
  }

  return query;
}

test.describe(
  'Image transforms on a cold API process',
  { tag: '@serial' },
  () => {
    test('serve concurrent first requests without crashing the API', async ({
      actor,
    }) => {
      test.setTimeout(timing.test);

      const owner = await actor('transform-race');
      const imageIds = await Promise.all(
        Array.from({ length: limits.images }, () =>
          owner.content.uploadImage(),
        ),
      );

      for (let round = 0; round < limits.rounds; round++) {
        const pid = await restartBackend();

        const statuses = await Promise.all(
          imageIds.flatMap((imageId) =>
            variants.map(async (variant) => ({
              request: `${imageId}.${variant.format} ${JSON.stringify(params(variant, round))}`,
              status: await owner.content
                .getImageContent(
                  imageId,
                  variant.format,
                  params(variant, round),
                )
                .catch(() => 0),
            })),
          ),
        );

        expect(
          statuses.filter(({ status }) => status !== 200),
          `round ${round}`,
        ).toEqual([]);
        expect(await healthy(), `round ${round}`).toBe(true);
        expect(backendPid(), `round ${round}`).toBe(pid);
      }
    });
  },
);
