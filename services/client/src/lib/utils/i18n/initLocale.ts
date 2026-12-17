import { locales } from '@slink/locales/data.js';
import '@slink/locales/js.loader.js';
import '@slink/locales/main.loader.svelte.js';
import { commitLocale, loadLocale } from 'wuchale/load-utils';

import { browser } from '$app/env';

import { runtimeTranslator } from '@slink/lib/utils/i18n/RuntimeTranslator.svelte';

type Activation = {
  locale?: string;
  latest: object;
  pending: Promise<void>;
};

const activation: Activation | undefined = browser
  ? {
      latest: {},
      pending: Promise.resolve(),
    }
  : undefined;

export async function activate(
  locale: string,
  signal?: AbortSignal,
): Promise<boolean> {
  const state = activation;
  if (!state || signal?.aborted) return false;
  const intent = {};
  state.latest = intent;
  if (state.locale === locale) return true;
  const current = () => state.latest === intent && !signal?.aborted;
  const pending = state.pending.then(async () => {
    if (!current()) return false;
    await loadLocale(locale, false);
    if (!current()) return false;
    commitLocale(locale);
    runtimeTranslator.locale = locale;
    state.locale = locale;
    return true;
  });
  state.pending = pending.then(
    () => undefined,
    () => undefined,
  );
  return pending;
}

export async function initLocale(locale: string): Promise<void> {
  const resolved = locales.find((value) => value === locale);
  if (resolved) await activate(resolved);
}
