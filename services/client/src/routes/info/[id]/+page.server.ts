import { error, redirect } from '@sveltejs/kit';

import { ForbiddenException, NotFoundException } from '@slink/api/Exceptions';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ params, locals, parent }) => {
  const parentData = await parent();

  const licensingEnabled =
    parentData.globalSettings?.media?.enableLicensing ?? false;

  try {
    const tags = await locals.api.tag.getMediaTags(params.id);

    const [item, licenses] = await Promise.all([
      locals.api.media.getDetails(params.id),
      licensingEnabled
        ? locals.api.media.getLicenses()
        : Promise.resolve({ licenses: [] }),
    ]);

    return {
      item: { ...item, tags: tags.data },
      licenses: licenses.licenses,
    };
  } catch (e: unknown) {
    if (e instanceof NotFoundException) {
      redirect(302, '/history');
    }

    if (e instanceof ForbiddenException) {
      error(e.status, e.message, {
        button: {
          text: 'Take me to my Uploads',
          href: '/history',
        },
      });
    }

    const message =
      e instanceof Error
        ? e.message
        : 'An error occurred. Please try again later.';

    error(500, message);
  }
};
