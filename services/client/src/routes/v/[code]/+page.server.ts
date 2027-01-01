import { probe } from '@slink/feature/Share/Reroute';
import { stages } from '@slink/feature/Video/clip';
import { error, redirect } from '@sveltejs/kit';

import { video } from '@slink/api/Response/Video/VideoResponse';

import { shareRoutes } from '@slink/lib/routes/share';
import { policies } from '@slink/lib/server/access/policies';
import * as short from '@slink/lib/server/share/short';

import { routes } from '@slink/utils/url/routes';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = async ({
  params,
  fetch,
  url,
  setHeaders,
  locals,
}) => {
  const location = await short.resolve('v', params.code, fetch);
  const formats = locals.globalSettings?.media?.formats ?? [];
  const target = short.video(url.origin, location, formats);

  if (!target) {
    redirect(302, short.absolute(url.origin, location), { external: true });
  }

  setHeaders({ 'cache-control': 'private, no-store' });

  let found = await probe(`/api/media/${target.file}${target.search}`, fetch);
  if (found.state === 'answered' && found.response.ok) {
    found = await probe(`/api/media/${target.id}`, fetch, 'GET');
  }

  if (found.state === 'locked') {
    return { shareId: found.share };
  }

  if (found.state === 'unavailable') {
    redirect(302, shareRoutes.unavailable);
  }

  if (!found.response.ok) {
    error(found.response.status);
  }

  const { description, media } = video.parse(await found.response.json());
  let poster: string | null = null;
  if (stages[media.poster].shown) {
    poster = `${url.origin}${routes.media.poster(target.id)}`;
  }

  return {
    video: {
      id: target.id,
      description: description ?? '',
      media: { ...media, url: `/media/${target.file}${target.search}` },
      page: short.absolute(url.origin, shareRoutes.video(params.code)),
      original: `${url.origin}/media/${target.file}`,
      poster,
    },
  };
};
