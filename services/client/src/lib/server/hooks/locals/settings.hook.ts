import { resolveSettingsCookies } from '@slink/lib/settings/SettingsPolicy';

import { defineHook } from '../define';

export default defineHook({
  init: (event) => {
    event.locals.settings = resolveSettingsCookies((name) =>
      event.cookies.get(name),
    );
  },
});
