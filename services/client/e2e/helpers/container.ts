import { execFileSync } from 'child_process';

import { COMPOSE_PROJECT } from './slink';

export function container(...args: string[]): string {
  return execFileSync(
    'docker',
    ['compose', '-p', COMPOSE_PROJECT, 'exec', '-T', 'slink', ...args],
    { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] },
  ).trim();
}
