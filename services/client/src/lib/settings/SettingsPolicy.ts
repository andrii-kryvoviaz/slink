import type { UserPreferencesResponse } from '@slink/api/Response/User/UserPreferencesResponse';

import type { CookieManager } from '@slink/lib/auth/CookieManager';
import type { CookiePolicy } from '@slink/lib/auth/CookiePolicy';
import {
  type Settings,
  type SettingsKey,
  defaultSettings,
  fields,
  settingsKeys,
} from '@slink/lib/settings/Schema';
import {
  resolveLocale,
  resolveTheme,
} from '@slink/lib/settings/Settings.enums';

import { tryJson } from '@slink/utils/string/json';

const timing = { cookie: 31536000 } as const;

function decode<K extends SettingsKey>(
  key: K,
  raw: string | undefined,
): Settings[K] {
  return fields[key].parse(raw ? tryJson(raw) : undefined);
}

export const settingsPolicy: CookiePolicy<SettingsKey> = {
  keys: settingsKeys,
  name: (key) => `settings.${key}`,
  encode: (value) =>
    typeof value === 'string' ? value : JSON.stringify(value),
  decode,
  options: { maxAge: timing.cookie, httpOnly: false, sameSite: 'strict' },
};

export const origin = {
  name: 'settings.account',
  options: { ...settingsPolicy.options, httpOnly: true },
} as const;

export function reset(cookies: CookieManager): void {
  cookies.use(settingsPolicy).clear();
  cookies.deleteCookie(origin.name);
}

export function resolveSettingsCookies(
  reader: (name: string) => string | undefined,
): Settings {
  const values = { ...defaultSettings };
  function read<K extends SettingsKey>(key: K) {
    values[key] = decode(key, reader(settingsPolicy.name(key)));
  }
  settingsKeys.forEach(read);
  return values;
}

type AccountSetting = {
  preference: keyof UserPreferencesResponse;
  resolve: (value: unknown) => string;
};

export const accountSettings = {
  theme: { preference: 'display.theme', resolve: resolveTheme },
  locale: { preference: 'display.language', resolve: resolveLocale },
} as const satisfies Partial<Record<SettingsKey, AccountSetting>>;

export type AccountSettingsKey = keyof typeof accountSettings;

export const accountSettingsPolicy: CookiePolicy<AccountSettingsKey> = {
  ...settingsPolicy,
  keys: Object.keys(accountSettings) as AccountSettingsKey[],
};
