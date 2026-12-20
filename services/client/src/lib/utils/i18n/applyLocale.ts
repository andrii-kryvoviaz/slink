import { refresh } from '@slink/lib/routing/refresh';
import type { Settings } from '@slink/lib/settings/Schema';
import type { Locale } from '@slink/lib/settings/Settings.enums';
import { activate } from '@slink/lib/utils/i18n/initLocale';

export async function applyLocale(
  locale: Locale,
  settings: Pick<Settings, 'locale'>,
  signal?: AbortSignal,
) {
  if (!(await activate(locale, signal)) || signal?.aborted) return;
  settings.locale = locale;
  await refresh();
}
