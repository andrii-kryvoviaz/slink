import { createAppSidebarItems } from '@slink/feature/Navigation/Sidebar/config';
import type { AppSidebarGroup } from '@slink/feature/Navigation/Sidebar/types';

import { SLINK_VERSION } from '$app/env/private';

import { isAdmin, isAuthorized } from '@slink/lib/auth/utils';
import { policies } from '@slink/lib/server/access/policies';

import type { LayoutServerLoad } from './$types';

export const _access = policies.signed;

export const load: LayoutServerLoad = async ({ depends, locals, request }) => {
  depends('app:settings', 'app:sso-providers', 'app:storage');

  const { settings, globalSettings, user, userPreferences } = locals;

  const userAgent = request.headers.get('user-agent') || '';

  const sidebarGroups: AppSidebarGroup[] = createAppSidebarItems({
    showAdmin: isAdmin(user),
    showSystemItems: true,
    showUploadItem: !user && !!globalSettings?.access?.allowGuestUploads,
    showUserItems: !!user,
  })
    .map((group) => ({
      ...group,
      items: group.items.filter(
        (item) =>
          !item.hidden &&
          (!item.roles || (user && isAuthorized(user, item.roles))),
      ),
    }))
    .filter(
      (group) =>
        !group.hidden &&
        group.items.length > 0 &&
        (!group.roles || (user && isAuthorized(user, group.roles))),
    );

  return {
    settings,
    globalSettings,
    user,
    userPreferences,
    userAgent,
    gatewayUrl: await locals.gateway.url(),
    sidebarGroups,
    version: SLINK_VERSION,
    storage: isAdmin(user)
      ? locals.api.storage.getUsage().then(
          (usage) => ({ usage: usage ?? null }),
          () => ({ failed: true as const }),
        )
      : null,
  };
};
