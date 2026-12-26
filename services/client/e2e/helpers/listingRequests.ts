import { type Page, type Route, expect } from '@playwright/test';

import { items } from './explore';

type UrlFilter = (url: URL) => boolean;

const anyPage: UrlFilter = () => true;
const firstPage: UrlFilter = (url) => !url.searchParams.has('cursor');

function captureGets(page: Page, pathname: string, accepts: UrlFilter) {
  const urls: string[] = [];

  page.on('request', (request) => {
    if (request.method() !== 'GET') return;
    const url = new URL(request.url());
    if (url.pathname !== pathname || !accepts(url)) return;
    urls.push(request.url());
  });

  return urls;
}

export function captureListingRequests(page: Page, pathname = items): string[] {
  return captureGets(page, pathname, anyPage);
}

export function sizes(requests: string[]) {
  return requests.map((url) => Number(new URL(url).searchParams.get('limit')));
}

export function captureFeedLoads(page: Page): string[] {
  return captureGets(page, items, firstPage);
}

export async function refresh(page: Page, listing: string) {
  const data = new URL(page.url()).pathname + '/__data.json';
  const pending = Promise.withResolvers<Route>();
  await page.route((url) => url.pathname === data, pending.resolve, {
    times: 1,
  });
  await page.route(
    (url) => url.pathname === listing && url.searchParams.has('cursor'),
    async (route) => {
      const response = await route.fetch();
      await route.fulfill({
        response,
        headers: { ...response.headers(), 'x-auth-refreshed': 'true' },
      });
    },
    { times: 1 },
  );

  return async (update?: () => Promise<void>) => {
    const route = await pending.promise;
    const response = await route.fetch();
    expect(response.ok()).toBe(true);
    try {
      await update?.();
    } finally {
      const done = page.waitForResponse(
        (result) => result.request() === route.request(),
      );
      await route.fulfill({ response });
      await (await done).finished();
    }
  };
}
