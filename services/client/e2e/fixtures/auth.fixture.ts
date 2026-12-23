import type { BrowserContext, Page } from '@playwright/test';

import { Locale } from '../helpers/Locale';
import { type Account, unique } from '../helpers/accounts';
import { ApiClient } from '../helpers/api';
import { type Gate, gate } from '../helpers/gate';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { hold } from '../helpers/ssr';
import { AdminSettingsPage } from '../pages/AdminSettingsPage';
import { AdminUsersPage } from '../pages/AdminUsersPage';
import { AwaitingApprovalPage } from '../pages/AwaitingApprovalPage';
import { BookmarksPage } from '../pages/BookmarksPage';
import { CollectionsPage } from '../pages/CollectionsPage';
import { ExplorePage } from '../pages/ExplorePage';
import { HistoryPage } from '../pages/HistoryPage';
import { ImageInfoPage } from '../pages/ImageInfoPage';
import { LayoutControls } from '../pages/LayoutControls';
import { LoginPage } from '../pages/LoginPage';
import { NotificationsPage } from '../pages/NotificationsPage';
import { PreferencesPage } from '../pages/PreferencesPage';
import { SharePage } from '../pages/SharePage';
import { SharesPage } from '../pages/SharesPage';
import { SignupPage } from '../pages/SignupPage';
import { SsoSettingsPage } from '../pages/SsoSettingsPage';
import { StorageSettingsPage } from '../pages/StorageSettingsPage';
import { UploadPage } from '../pages/UploadPage';
import { accountForWorker, test as base, expect } from './worker-auth.fixture';

function deepMerge(
  target: Record<string, any>,
  source: Record<string, any>,
): Record<string, any> {
  const result = { ...target };
  for (const key of Object.keys(source)) {
    if (
      source[key] &&
      typeof source[key] === 'object' &&
      !Array.isArray(source[key]) &&
      target[key] &&
      typeof target[key] === 'object'
    ) {
      result[key] = deepMerge(target[key], source[key]);
    } else {
      result[key] = source[key];
    }
  }
  return result;
}

export type SettingsApi = {
  set: (category: string, settings: Record<string, unknown>) => Promise<void>;
};

type Hold = (
  url?: Parameters<typeof gate>[1],
  method?: string,
  options?: Parameters<typeof gate>[3] & { page?: Page },
) => Promise<Gate>;

export type SignIn = (account: Account) => Promise<Page>;

type AuthFixtures = {
  testUser: Account;
  loginPage: LoginPage;
  signupPage: SignupPage;
  awaitingApprovalPage: AwaitingApprovalPage;
  bookmarksPage: BookmarksPage;
  uploadPage: UploadPage;
  sharePage: SharePage;
  sharesPage: SharesPage;
  imageInfoPage: ImageInfoPage;
  explorePage: ExplorePage;
  historyPage: HistoryPage;
  collectionsPage: CollectionsPage;
  notificationsPage: NotificationsPage;
  preferencesPage: PreferencesPage;
  adminSettingsPage: AdminSettingsPage;
  adminUsersPage: AdminUsersPage;
  ssoSettingsPage: SsoSettingsPage;
  storageSettingsPage: StorageSettingsPage;
  layoutControls: LayoutControls;
  api: ApiClient;
  actor: (label?: string) => Promise<ApiClient>;
  localeHelper: Locale;
  settingsApi: SettingsApi;
  hold: Hold;
  signIn: SignIn;
};

export const test = base.extend<AuthFixtures>({
  testUser: async ({}, use) => {
    await use(
      accountForWorker(test.info().project.name, test.info().parallelIndex),
    );
  },

  loginPage: async ({ page }, use) => {
    await use(new LoginPage(page));
  },

  signupPage: async ({ page }, use) => {
    await use(new SignupPage(page));
  },

  awaitingApprovalPage: async ({ page }, use) => {
    await use(new AwaitingApprovalPage(page));
  },

  uploadPage: async ({ page }, use) => {
    await use(new UploadPage(page));
  },

  sharePage: async ({ page }, use) => {
    await use(new SharePage(page));
  },

  sharesPage: async ({ page }, use) => {
    await use(new SharesPage(page));
  },

  imageInfoPage: async ({ page }, use) => {
    await use(new ImageInfoPage(page));
  },

  explorePage: async ({ page }, use) => {
    await use(new ExplorePage(page));
  },

  bookmarksPage: async ({ page }, use) => {
    await use(new BookmarksPage(page));
  },

  historyPage: async ({ page }, use) => {
    await use(new HistoryPage(page));
  },

  collectionsPage: async ({ page }, use) => {
    await use(new CollectionsPage(page));
  },

  notificationsPage: async ({ page }, use) => {
    await use(new NotificationsPage(page));
  },

  preferencesPage: async ({ page }, use) => {
    await use(new PreferencesPage(page));
  },

  adminSettingsPage: async ({ page }, use) => {
    await use(new AdminSettingsPage(page));
  },

  adminUsersPage: async ({ page }, use) => {
    await use(new AdminUsersPage(page));
  },

  ssoSettingsPage: async ({ page }, use) => {
    await use(new SsoSettingsPage(page));
  },

  storageSettingsPage: async ({ page }, use) => {
    await use(new StorageSettingsPage(page));
  },

  layoutControls: async ({ page }, use) => {
    await use(new LayoutControls(page));
  },

  api: async ({ workerApi }, use) => {
    await use(workerApi);
  },

  actor: async ({}, use) => {
    await use((label = 'actor') => provisionUser(unique(label)));
  },

  localeHelper: async ({ page, api }, use) => {
    await use(new Locale(page, api));
  },

  hold: async ({ page }, use) => {
    const gates: Gate[] = [];

    await use(async (url, method, { page: target = page, ...options } = {}) => {
      let held: Gate;
      if (url) held = await gate(target, url, method, options);
      else held = await hold(target);
      gates.push(held);
      return held;
    });

    for (const held of gates) held.release();
  },

  signIn: async ({ browser }, use) => {
    const contexts: BrowserContext[] = [];

    await use(async (account) => {
      const context = await signInContext(browser, account);
      contexts.push(context);
      return context.newPage();
    });

    await Promise.all(contexts.map((context) => context.close()));
  },

  settingsApi: async ({ api }, use) => {
    const pending: Array<{ category: string; settings: object }> = [];

    await use({
      set: async (category: string, settings: Record<string, unknown>) => {
        const allSettings = await api.settings.getSettings();
        const current = allSettings[category] ?? {};
        pending.push({ category, settings: { ...current } });
        const merged = deepMerge(current, settings as Record<string, any>);
        await api.settings.updateSettings(category, merged);
      },
    });

    for (const { category, settings } of pending.reverse()) {
      await api.settings.updateSettings(category, settings);
    }
  },
});

export { expect };
