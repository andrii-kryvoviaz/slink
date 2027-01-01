import { execFileSync } from 'child_process';

import { COMPOSE_PROJECT } from './slink';

export function output(...args: string[]): Buffer {
  return execFileSync(
    'docker',
    ['compose', '-p', COMPOSE_PROJECT, 'exec', '-T', 'slink', ...args],
    { stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: Infinity },
  );
}

export function container(...args: string[]): string {
  return output(...args)
    .toString()
    .trim();
}
