import type { Page, Request } from '@playwright/test';

export const items = '/api/feeds/explore/items';
export const topic = 'feeds/explore';

export type Method = 'POST' | 'DELETE';

export function changes(request: Request, method: Method): boolean {
  return (
    request.method() === method && new URL(request.url()).pathname === items
  );
}

export function capture(page: Page): Array<{ method: string; body: unknown }> {
  const sent: Array<{ method: string; body: unknown }> = [];

  page.on('request', (request) => {
    if (new URL(request.url()).pathname !== items) return;
    sent.push({ method: request.method(), body: request.postDataJSON() });
  });

  return sent;
}
