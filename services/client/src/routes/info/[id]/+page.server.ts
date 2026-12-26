import { error, redirect } from '@sveltejs/kit';

import {
  ForbiddenException,
  NotFoundException,
  ValidationException,
} from '@slink/api/Exceptions';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ params, locals, parent }) => {
  const parentData = await parent();

  const licensingEnabled =
    parentData.globalSettings?.media?.enableLicensing ?? false;

  try {
    const imageTags = await locals.api.tag
      .getImageTags(params.id)
      .catch((cause: unknown) => {
        if (cause instanceof ValidationException)
          throw new ForbiddenException();
        throw cause;
      });

    const [image, licenses] = await Promise.all([
      locals.api.image.getDetails(params.id),
      licensingEnabled
        ? locals.api.image.getLicenses()
        : Promise.resolve({ licenses: [] }),
    ]);

    return {
      image: { ...image, tags: imageTags.data },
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
