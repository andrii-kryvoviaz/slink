import type { Page } from '@playwright/test';
import path from 'path';

import { containers } from './uniqueVideo';

export function originals(page: Page, ...ids: string[]) {
  const requested: string[] = [];
  page.on('request', (request) => {
    const { pathname } = new URL(request.url());
    if (!Object.hasOwn(containers, path.extname(pathname))) return;
    if (ids.some((id) => pathname.includes(id))) requested.push(request.url());
  });
  return requested;
}
