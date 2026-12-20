import {
  type AccountSettingsKey,
  accountSettings,
  accountSettingsPolicy,
  origin,
  reset,
} from '@slink/lib/settings/SettingsPolicy';

import { defineHook } from '../define';

export default defineHook({
  init: (event) => {
    if (!event.locals.user) {
      if (event.cookies.get(origin.name) === 'true') {
        reset(event.locals.cookies);
      }
      return;
    }

    event.locals.cookies.setCookie(origin.name, 'true', origin.options);

    const scope = event.locals.cookies.use(accountSettingsPolicy);

    for (const [key, { preference, resolve }] of Object.entries(
      accountSettings,
    )) {
      scope.set(
        key as AccountSettingsKey,
        resolve(event.locals.userPreferences?.[preference]),
      );
    }
  },
});
