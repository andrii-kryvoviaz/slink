import { MediaQuery } from 'svelte/reactivity';

import {
  type Settings,
  type SettingsKey,
  defaultSettings,
  settingsKeys,
} from '@slink/lib/settings/Schema';
import { Mode } from '@slink/lib/settings/Settings.enums';
import {
  resolveSettingsCookies,
  settingsPolicy,
} from '@slink/lib/settings/SettingsPolicy';

import { cookie } from '@slink/utils/http/cookie';

export type SidebarState = Settings['sidebar'];
export type NavigationState = Settings['navigation'];
export type UserAdminState = Settings['userAdmin'];
export type TableState = Settings['table'];
export type TableKey = keyof TableState;
export type HistoryState = Settings['history'];
export type ExploreState = Settings['explore'];
export type TagsState = Settings['tags'];
export type ShareState = Settings['share'];
export type CommentState = Settings['comment'];
export type UploadOptionsState = Settings['uploadOptions'];
export type BannersState = Settings['banners'];
export type CollectionsState = Settings['collections'];
export type BookmarksState = Settings['bookmarks'];
export type ShareFormat = ShareState['format'];
export type CollectionLoadStrategy = CollectionsState['loadStrategy'];
export type TableKeySettings = TableState[keyof TableState];

export type CookieSettings = Partial<Settings>;

function fresh<K extends SettingsKey>(key: K): Settings[K] {
  return structuredClone(defaultSettings[key]);
}

function value<K extends SettingsKey>(source: Settings, key: K): Settings[K] {
  return source[key];
}

function write<K extends SettingsKey>(
  target: Settings,
  key: K,
  value: Settings[K],
) {
  target[key] = value;
}

export class UserSettings implements Settings {
  mode = $state(fresh('mode'));
  theme = $state(fresh('theme'));
  locale = $state(fresh('locale'));
  sidebar = $state(fresh('sidebar'));
  navigation = $state(fresh('navigation'));
  userAdmin = $state(fresh('userAdmin'));
  table = $state(fresh('table'));
  history = $state(fresh('history'));
  explore = $state(fresh('explore'));
  tags = $state(fresh('tags'));
  share = $state(fresh('share'));
  comment = $state(fresh('comment'));
  uploadOptions = $state(fresh('uploadOptions'));
  banners = $state(fresh('banners'));
  collections = $state(fresh('collections'));
  bookmarks = $state(fresh('bookmarks'));

  private readonly system = new MediaQuery('prefers-color-scheme: dark');

  readonly dark = $derived.by(() => {
    if (this.mode === Mode.SYSTEM) return this.system.current;
    return this.mode === Mode.DARK;
  });

  constructor(initial: CookieSettings) {
    this.apply(initial);
  }

  static read(): UserSettings {
    return new UserSettings(resolveSettingsCookies((name) => cookie.get(name)));
  }

  private apply(data: CookieSettings): void {
    settingsKeys.forEach((key) => {
      const value = data[key];
      if (value !== undefined) write(this, key, value);
    });
  }

  persist(): () => void {
    return $effect.root(() => {
      settingsKeys.forEach((key) => {
        let last = settingsPolicy.encode($state.snapshot(value(this, key)));
        $effect(() => {
          const current = settingsPolicy.encode(
            $state.snapshot(value(this, key)),
          );
          if (current === last) return;
          last = current;
          cookie.set(
            settingsPolicy.name(key),
            current,
            settingsPolicy.options.maxAge,
          );
        });
      });
    });
  }
}
