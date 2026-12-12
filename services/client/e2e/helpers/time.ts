import { expect } from '@playwright/test';

import type { ApiClient } from './api';

const timing = { poll: 100 } as const;

export async function tick(api: ApiClient) {
  const current = await api.serverTime();
  await expect
    .poll(() => api.serverTime(), { intervals: [timing.poll] })
    .toBeGreaterThan(current);
}
