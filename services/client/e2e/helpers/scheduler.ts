import { expect } from '@playwright/test';

import { container } from './container';

const SERVICE = '/run/service/scheduler';

export async function paused<T>(action: () => Promise<T>): Promise<T> {
  container('s6-svc', '-d', SERVICE);
  try {
    await expect
      .poll(() => container('s6-svstat', '-o', 'up', SERVICE))
      .toBe('false');
    return await action();
  } finally {
    container('s6-svc', '-u', SERVICE);
  }
}
