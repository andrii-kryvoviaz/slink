import { error, redirect } from '@sveltejs/kit';

import { API_URL } from '$app/env/private';

import { policies } from '@slink/lib/server/access/policies';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

type ResolveResult =
  { kind: 'redirect'; location: string } | { kind: 'unavailable' };

async function resolveShortCode(
  code: string,
  apiUrl: string,
  fetch: typeof globalThis.fetch,
): Promise<ResolveResult> {
  const response = await fetch(`${apiUrl}/c/${encodeURIComponent(code)}`, {
    redirect: 'manual',
  });

  if (response.status === 302 || response.status === 301) {
    const location = response.headers.get(/* @wc-ignore */ 'Location');

    if (!location) {
      error(502);
    }

    return { kind: 'redirect', location };
  }

  return { kind: 'unavailable' };
}

function resolveUrl(origin: string, location: string): string {
  if (location.startsWith('/')) {
    return `${origin}${location}`;
  }

  return location;
}

async function opens(
  result: ResolveResult,
  origin: string,
  api: App.Locals['api'],
): Promise<boolean> {
  if (result.kind === 'unavailable') {
    return false;
  }

  const { pathname } = new URL(resolveUrl(origin, result.location));
  const [, id] = pathname.match(/^\/collection\/([^/]+)$/) ?? [];
  if (!id) {
    return false;
  }

  try {
    await api.collection.getById(id);
    return true;
  } catch {
    return false;
  }
}

export const load: PageServerLoad = async ({ params, fetch, url, locals }) => {
  const apiUrl = API_URL || 'http://localhost:8080';
  const result = await resolveShortCode(params.code, apiUrl, fetch);

  if (locals.gateway.gated && !(await opens(result, url.origin, locals.api))) {
    await locals.gateway.redirect(url.pathname + url.search);
  }

  if (result.kind === 'unavailable') {
    return {
      unavailable: true,
    };
  }

  redirect(302, resolveUrl(url.origin, result.location), { external: true });
};
