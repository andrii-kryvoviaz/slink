import { browser } from '$app/env';

type TranslatorFn = (message: string) => string;

export class RuntimeTranslator {
  _locale = $state('en');
  _translator: TranslatorFn = (message) => message;

  get locale(): string {
    return this._locale;
  }

  set locale(value: string) {
    if (browser) {
      this._locale = value;
    }
  }

  registerTranslator(fn: TranslatorFn): void {
    this._translator = fn;
  }
}

export const runtimeTranslator = new RuntimeTranslator();

export function t(message: string): string {
  runtimeTranslator._locale;
  return runtimeTranslator._translator(message);
}
