// See https://kit.svelte.dev/docs/types#app
// for information about these interfaces
import type { AppSidebarGroup } from '@slink/feature/Navigation/Sidebar/types';

import type { ApiClientType } from '@slink/api/Client';
import type { StorageUsageResponse } from '@slink/api/Resources/StorageResource';
import type { UserPreferencesResponse } from '@slink/api/Response/User/UserPreferencesResponse';

import type { CookieManager } from '@slink/lib/auth/CookieManager';
import type { Gateway } from '@slink/lib/auth/Gateway';
import type { User } from '@slink/lib/auth/Type/User';
import type { Settings } from '@slink/lib/settings/Schema';
import type { PublicSettings } from '@slink/lib/settings/Type/GlobalSettings';
import type { UploadPolicy } from '@slink/lib/settings/UploadPolicy';

declare global {
  namespace App {
    interface Error {
      status?: number;
      message?: string;
      button?: {
        text: string;
        href: string;
      };
    }
    interface Locals {
      api: ApiClientType;
      settings: Settings;
      globalSettings: PublicSettings | null;
      user: User | null;
      userPreferences: UserPreferencesResponse | null;
      uploadPolicy: UploadPolicy;
      cookies: CookieManager;
      gateway: Gateway;
    }
    interface PageData {
      settings: Settings;
      userAgent: string;
      gatewayUrl: string;
      sidebarGroups?: AppSidebarGroup[];
      version?: string;
      storage?: Promise<
        { usage: StorageUsageResponse | null } | { failed: true }
      > | null;
      uploadPolicy?: UploadPolicy;
      user?: User | null;
    }
    interface PageState {
      upload?: string;
    }
    // interface Platform {}
  }

  interface String {
    capitalizeFirstLetter(): string;
    toFormattedHtml(): string;
    decodeHtmlEntities(): string;
  }
}

export {};
