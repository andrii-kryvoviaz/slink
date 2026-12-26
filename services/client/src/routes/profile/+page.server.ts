import { error, fail } from '@sveltejs/kit';

import { HttpException } from '@slink/api/Exceptions';

import { Auth } from '@slink/lib/auth/Auth';
import { Session } from '@slink/lib/auth/Session';

import { formData } from '@slink/utils/form/formData';

import type { Actions } from './$types';
import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals, parent }) => {
  await parent();

  const { user } = locals;

  if (!user) {
    error(401);
  }

  return {
    user,
    globalSettings: locals.globalSettings,
  };
};

export const actions: Actions = {
  changePassword: async ({ request, locals, cookies }) => {
    const { old_password, password, confirm } = await formData(request);

    try {
      await Auth.replace(
        () =>
          locals.api.user.changePassword({ old_password, password, confirm }),
        { cookies, cookieManager: locals.cookies },
      );
    } catch (e) {
      if (e instanceof HttpException) {
        return fail(422, {
          section: 'password',
          errors: e.errors,
        });
      }

      return fail(500, {
        section: 'password',
        errors: { message: 'Something went wrong. Please try again later.' },
      });
    }

    return {
      section: 'password',
      passwordWasChanged: true,
    };
  },
  updateProfile: async ({ request, locals, cookies }) => {
    const { user } = locals;

    if (!user) {
      return fail(401);
    }

    const { display_name } = await formData(request);

    if (user.displayName === display_name) {
      return fail(422, {
        section: 'profile',
        errors: {
          display_name: 'Display name is the same as the current one.',
        },
        displayName: display_name,
      });
    }

    try {
      await locals.api.user.updateProfile({
        display_name,
      });
    } catch (e) {
      if (e instanceof HttpException) {
        return fail(422, {
          section: 'profile',
          errors: e.errors,
          displayName: display_name,
        });
      }

      return fail(500, {
        section: 'profile',
        errors: { message: 'Something went wrong. Please try again later.' },
      });
    }

    await Session.set(cookies.get('sessionId'), {
      user: {
        ...user,
        displayName: display_name,
      },
    });

    return {
      section: 'profile',
      profileWasUpdated: true,
      displayName: display_name,
    };
  },
} satisfies Actions;
