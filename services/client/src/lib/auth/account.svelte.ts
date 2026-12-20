import { page } from '$app/state';

import { isAdmin } from '@slink/lib/auth/utils';

export const account = {
  get user() {
    return page.data.user ?? null;
  },
  get signed() {
    return account.user !== null;
  },
  get admin() {
    return isAdmin(account.user);
  },
  is(id: string | null | undefined): boolean {
    if (!id) return false;
    return account.user?.id === id;
  },
};
