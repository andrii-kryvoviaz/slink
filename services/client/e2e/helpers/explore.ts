import type { Request } from '@playwright/test';

export const items = '/api/feeds/explore/items';
export const topic = 'feeds/explore';

export type Method = 'POST' | 'DELETE';

export function changes(request: Request, method: Method): boolean {
  return (
    request.method() === method && new URL(request.url()).pathname === items
  );
}
