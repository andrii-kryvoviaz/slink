import { error, redirect } from '@sveltejs/kit';

import { crawlerDetect } from '#lib/utils/http/CrawlerDetect.js';
import { API_URL } from '$app/env/private';

import type { ResourceItem } from '@slink/api/Response/Resource/ResourceResponse';

import { policies } from '@slink/lib/server/access/policies';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

type OgMeta = {
  url: string;
  title: string;
  description: string;
  imageUrl: string;
  mimeType: string;
  width: string;
  height: string;
};

async function resolveShortCode(
  code: string,
  apiUrl: string,
  fetch: typeof globalThis.fetch,
): Promise<string> {
  const response = await fetch(`${apiUrl}/i/${encodeURIComponent(code)}`, {
    redirect: 'manual',
  });

  if (response.status !== 302 && response.status !== 301) {
    error(response.status);
  }

  const location = response.headers.get(/* @wc-ignore */ 'Location');
  if (!location) {
    error(502);
  }

  return location;
}

function resolveUrl(origin: string, location: string): string {
  if (location.startsWith('/')) {
    return `${origin}${location}`;
  }

  return location;
}

async function buildOgMeta(
  location: string,
  code: string,
  origin: string,
  apiUrl: string,
  fetch: typeof globalThis.fetch,
): Promise<OgMeta> {
  const match = location.match(/\/(?:image|media)\/([^.]+)\.(\w+)/);
  if (!match) {
    redirect(302, resolveUrl(origin, location), { external: true });
  }

  const [, imageId, ext] = match;

  const defaults: OgMeta = {
    url: `${origin}/i/${code}`,
    title: code,
    description: '',
    imageUrl: resolveUrl(origin, location),
    mimeType: `image/${ext}`,
    width: '',
    height: '',
  };

  try {
    const metaResponse = await fetch(`${apiUrl}/api/media/${imageId}`);
    if (metaResponse.ok) {
      const data: ResourceItem = await metaResponse.json();
      if (data.type !== 'image') return defaults;
      return {
        ...defaults,
        title: data.media.fileName || code,
        description: data.description || '',
        mimeType: data.media.mimeType || defaults.mimeType,
        width: data.media.width ? String(data.media.width) : '',
        height: data.media.height ? String(data.media.height) : '',
      };
    }
  } catch {
    console.warn('Failed to fetch image metadata for OG tags, using defaults');
  }

  return defaults;
}

export const load: PageServerLoad = async ({ params, fetch, request, url }) => {
  const apiUrl = API_URL || 'http://localhost:8080';
  const location = await resolveShortCode(params.code, apiUrl, fetch);

  if (
    !crawlerDetect.isCrawler(request.headers.get(/* @wc-ignore */ 'User-Agent'))
  ) {
    redirect(302, resolveUrl(url.origin, location), { external: true });
  }

  return {
    ogMeta: await buildOgMeta(location, params.code, url.origin, apiUrl, fetch),
  };
};
