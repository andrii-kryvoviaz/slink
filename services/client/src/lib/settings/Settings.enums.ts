import { z } from 'zod';

export enum Mode {
  LIGHT = 'light',
  DARK = 'dark',
  SYSTEM = 'system',
}

export enum Theme {
  DEFAULT = 'default',
  NORD = 'nord',
  CATPPUCCIN = 'catppuccin',
  GRUVBOX = 'gruvbox',
  ROSE_PINE = 'rose-pine',
  TOKYO_NIGHT = 'tokyo-night',
  EVERFOREST = 'everforest',
  MONOCHROME = 'monochrome',
}

export enum Locale {
  EN = 'en',
  DE = 'de',
  ES = 'es',
  FR = 'fr',
  IT = 'it',
  PL = 'pl',
  UK = 'uk',
  JA = 'ja',
  ZH = 'zh',
  AR = 'ar',
}

export const mode = z.enum(Mode).catch(Mode.SYSTEM);
export const theme = z.enum(Theme).catch(Theme.DEFAULT);
export const locale = z.enum(Locale).catch(Locale.EN);

export const resolveMode = mode.parse;
export const resolveTheme = theme.parse;
export const resolveLocale = locale.parse;

export const supportedViewModes = {
  userAdmin: ['grid', 'list'],
  history: ['grid', 'list', 'table'],
  explore: ['grid', 'list'],
  tags: ['table', 'tree'],
  collections: ['grid', 'table'],
  bookmarks: ['grid', 'list'],
} as const;

export type ViewModeSettingsKey = keyof typeof supportedViewModes;
export type ViewMode = (typeof supportedViewModes)[ViewModeSettingsKey][number];

export const defaultViewModes = {
  userAdmin: 'list',
  history: 'table',
  explore: 'grid',
  tags: 'table',
  collections: 'grid',
  bookmarks: 'grid',
} satisfies {
  [K in ViewModeSettingsKey]: (typeof supportedViewModes)[K][number];
};
