import { fail, redirect } from '@sveltejs/kit';

import { HttpException, ValidationException } from '@slink/api/Exceptions';
import type { SsoSessionResponse } from '@slink/api/Resources/SsoResource';

import { SsoError, SsoLink, SsoSession } from '@slink/lib/auth/sso';
import { restart } from '@slink/lib/auth/sso.language';
import { policies } from '@slink/lib/server/access/policies';

import { formData } from '@slink/utils/form/formData';
import { authRoutes } from '@slink/utils/url/routes/auth';

import type {
  Actions,
  PageServerLoad,
  PageServerLoadEvent,
  RequestEvent,
} from './$types';

export const _access = policies.open;

function pending(event: RequestEvent | PageServerLoadEvent) {
  const link = SsoLink.read(event, event.params.id);
  if (!link) {
    SsoError.redirect(event, restart());
  }

  return link;
}

export const load: PageServerLoad = (event) => ({
  email: pending(event).email,
});

export const actions: Actions = {
  password: async (event) => {
    const { password } = await formData(event.request);
    const { token } = pending(event);

    let response: SsoSessionResponse;

    try {
      response = await event.locals.api.sso.link({ token, password });
    } catch (e) {
      if (e instanceof ValidationException && e.fields.password) {
        return fail(422, { errors: e.errors });
      }

      if (e instanceof HttpException) {
        SsoLink.clear(event, event.params.id);
        SsoError.handle(event, e);
      }

      return fail(500, {
        errors: { message: 'Something went wrong. Please try again later.' },
      });
    }

    SsoLink.clear(event, event.params.id);

    try {
      return await SsoSession.open(event, response);
    } catch (e) {
      SsoError.handle(event, e);
    }
  },
  cancel: (event) => {
    SsoLink.clear(event, event.params.id);
    redirect(302, authRoutes.login);
  },
} satisfies Actions;
