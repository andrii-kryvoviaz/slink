import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals }) => {
  return {
    user: locals.user,
    externalUploadAutoPublish:
      locals.userPreferences?.['image.externalUploadAutoPublish'] ?? false,
  };
};
