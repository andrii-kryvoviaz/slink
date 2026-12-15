import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ cookies, locals }) => {
  const userId = cookies.get('createdUserId');

  if (!userId) {
    return locals.gateway.redirect();
  }

  const response = await locals.api.user.checkStatus(userId);
  const { status } = response;

  return {
    userId,
    status,
  };
};
