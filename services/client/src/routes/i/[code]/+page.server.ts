import { redirect } from '@sveltejs/kit';

import { crawlerDetect } from '#lib/utils/http/CrawlerDetect.js';
import { API_URL } from '$app/env/private';

import { preview } from '@slink/api/Response/Image/Preview';

import { shareRoutes } from '@slink/lib/routes/share';
import { policies } from '@slink/lib/server/access/policies';
import * as short from '@slink/lib/server/share/short';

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

async function buildOgMeta(
  location: string,
  code: string,
  origin: string,
  apiUrl: string,
  fetch: typeof globalThis.fetch,
): Promise<OgMeta> {
  const match = location.match(/\/(?:image|media)\/([^.]+)\.(\w+)/);
  if (!match) {
    redirect(302, short.absolute(origin, location), { external: true });
  }

  const [, imageId, ext] = match;

  const defaults: OgMeta = {
    url: `${origin}/i/${code}`,
    title: code,
    description: '',
    imageUrl: short.absolute(origin, location),
    mimeType: `image/${ext}`,
    width: '',
    height: '',
  };

  try {
    const metaResponse = await fetch(`${apiUrl}/api/media/${imageId}`);
    if (metaResponse.ok) {
      const { data } = preview.safeParse(await metaResponse.json());
      if (!data) return defaults;

      const { media, description } = data;
      return {
        ...defaults,
        title: media.fileName || code,
        description: description || '',
        mimeType: media.mimeType || defaults.mimeType,
        width: String(media.width || ''),
        height: String(media.height || ''),
      };
    }
  } catch {
    console.warn('Failed to fetch image metadata for OG tags, using defaults');
  }

  return defaults;
}

export const load: PageServerLoad = async ({
  params,
  fetch,
  request,
  url,
  locals,
}) => {
  const apiUrl = API_URL || 'http://localhost:8080';
  const location = await short.resolve('i', params.code, fetch);

  const formats = locals.globalSettings?.media?.formats ?? [];

  if (short.video(url.origin, location, formats)) {
    const page = short.absolute(url.origin, shareRoutes.video(params.code));
    redirect(302, page, { external: true });
  }

  if (
    !crawlerDetect.isCrawler(request.headers.get(/* @wc-ignore */ 'User-Agent'))
  ) {
    redirect(302, short.absolute(url.origin, location), { external: true });
  }

  return {
    ogMeta: await buildOgMeta(location, params.code, url.origin, apiUrl, fetch),
  };
};
