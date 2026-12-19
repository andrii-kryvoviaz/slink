import { Application } from '#lib/application/index.js';
import { browser } from '$app/env';

import { UserSettings } from '@slink/lib/settings/UserSettings.svelte';
import { initLocale } from '@slink/lib/utils/i18n/initLocale';

import '@slink/utils/string/stringExtensions';

import type { LayoutLoad } from './$types';

export const load: LayoutLoad = async ({ fetch, data }) => {
  const api = await Application.initialize(fetch, data.gatewayUrl);

  if (!browser)
    return { ...data, api, settings: new UserSettings(data.settings) };

  const settings = UserSettings.read();
  await initLocale(settings.locale);

  return { ...data, api, settings };
};
