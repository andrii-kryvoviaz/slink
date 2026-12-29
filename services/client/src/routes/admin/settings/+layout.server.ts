import type { MediaSettings } from '@slink/lib/settings/Type/MediaSettings';

import type { LayoutServerLoad } from './$types';

const ensureAllowedFormats = (media?: Partial<MediaSettings>): void => {
  if (!media) {
    return;
  }

  media.allowedFormats ??= 'all';
};

export const load: LayoutServerLoad = async ({ parent, locals, depends }) => {
  await parent();
  depends('app:settings');

  const api = locals.api;

  const [adminSettings, defaultSettings] = await Promise.all([
    api.setting.getGlobalSettings(),
    api.setting.getSettings({ provider: 'default' }),
  ]);

  ensureAllowedFormats(adminSettings.media);
  ensureAllowedFormats(defaultSettings.media);

  return {
    adminSettings,
    defaultSettings,
  };
};
