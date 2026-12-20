import { access } from '@slink/lib/server/access';

import { defineHook } from '../define';

export default defineHook({
  handle: async ({ event, resolve }) => {
    const guard = await access.denial(event);

    if (guard) {
      return guard.deny(event);
    }

    return resolve(event);
  },
});
