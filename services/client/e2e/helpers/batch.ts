import type { Page } from '@playwright/test';

type Operation = 'tags' | 'collections' | 'visibility' | 'delete';

export function endpoint(operation: Operation): string {
  return `/api/media/batch/${operation}`;
}

export function answer(page: Page, operation: Operation) {
  return page.waitForResponse(
    (response) =>
      response.request().method() === 'POST' &&
      new URL(response.url()).pathname === endpoint(operation),
  );
}

export function capture(page: Page, operation: Operation): unknown[] {
  const sent: unknown[] = [];

  page.on('request', (request) => {
    if (request.method() !== 'POST') return;
    if (new URL(request.url()).pathname !== endpoint(operation)) return;
    sent.push(request.postDataJSON());
  });

  return sent;
}
