import { loadLocale } from 'wuchale/load-utils';

import { refresh } from '@slink/lib/routing/refresh';
import type { Settings } from '@slink/lib/settings/Schema';
import type { Locale } from '@slink/lib/settings/Settings.enums';
import { runtimeTranslator } from '@slink/lib/utils/i18n';

export async function applyLocale(
  locale: Locale,
  settings: Pick<Settings, 'locale'>,
) {
  await loadLocale(locale);
  runtimeTranslator.locale = locale;
  settings.locale = locale;
  await refresh();
}
