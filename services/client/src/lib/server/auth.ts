import { getRequestEvent } from '$app/server';

import type { User } from '@slink/lib/auth/Type/User';

export async function signed(): Promise<User> {
  const { locals } = getRequestEvent();
  if (locals.user) return locals.user;
  return locals.gateway.redirect();
}
