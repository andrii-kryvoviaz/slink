import type { APIRequestContext } from '@playwright/test';

import { resolveBaseURL } from './session';

export const visitors = {
  browser: { accept: 'text/html' },
  crawler: {
    'user-agent':
      'Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)',
  },
} as const;

export async function answer(
  request: APIRequestContext,
  url: string,
  headers: Record<string, string>,
) {
  const response = await request.get(url, { headers, maxRedirects: 0 });

  const location = response.headers()['location'];

  return {
    status: response.status(),
    location: location && new URL(location, resolveBaseURL()).href,
  };
}
