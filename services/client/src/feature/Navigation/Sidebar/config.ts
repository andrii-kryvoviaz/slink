import { GITHUB } from '#lib/constants/app.js';
import Icon from '@iconify/svelte';

import type {
  AppSidebarGroup,
  NavMainItem,
  SidebarConfig,
  SidebarData,
} from './types';

export const createAppSidebarItems = (options?: {
  showAdmin?: boolean;
  showSystemItems?: boolean;
  showUploadItem?: boolean;
  showUserItems?: boolean;
  customGroups?: AppSidebarGroup[];
}): AppSidebarGroup[] => {
  const {
    showAdmin = false,
    showSystemItems = true,
    showUploadItem = false,
    showUserItems = false,
    customGroups = [],
  } = options || {};

  const baseGroups: AppSidebarGroup[] = [
    {
      id: 'main',
      items: [
        {
          id: 'explore',
          title: 'Explore',
          icon: 'ph:compass',
          href: '/explore',
        },
        ...(showUploadItem
          ? [
              {
                id: 'upload',
                title: 'Upload',
                icon: 'ph:plus',
                href: '/upload',
              },
            ]
          : []),
        ...(showUserItems
          ? [
              {
                id: 'history',
                title: 'History',
                icon: 'ph:clock-counter-clockwise',
                href: '/history',
              },
              {
                id: 'tags',
                title: 'Tags',
                icon: 'ph:tag',
                href: '/tags',
              },
              {
                id: 'collections',
                title: 'Collections',
                icon: 'ph:folder',
                href: '/collections',
              },
              {
                id: 'shares',
                title: 'Shares',
                icon: 'ph:paper-plane-tilt-duotone',
                href: '/shares',
              },
              {
                id: 'bookmarks',
                title: 'Bookmarks',
                icon: 'ph:bookmark-simple',
                href: '/bookmarks',
              },
              {
                id: 'notifications',
                title: 'Notifications',
                icon: 'ph:bell',
                href: '/notifications',
              },
            ]
          : []),
      ],
    },
  ];

  if (showAdmin) {
    baseGroups.push({
      id: 'admin',
      title: 'Administration',
      items: [
        {
          id: 'dashboard',
          title: 'Dashboard',
          icon: 'ph:chart-line',
          href: '/admin/dashboard',
        },
        {
          id: 'users',
          title: 'Users',
          icon: 'ph:users',
          href: '/admin/user',
        },
        {
          id: 'admin-settings',
          title: 'Settings',
          icon: 'ph:gear-fine-light',
          href: '/admin/settings',
          children: [
            {
              id: 'settings-image',
              title: 'Image Settings',
              icon: 'solar:gallery-linear',
              href: '/admin/settings/image',
            },
            {
              id: 'settings-storage',
              title: 'Storage Configuration',
              icon: 'solar:database-linear',
              href: '/admin/settings/storage',
            },
            {
              id: 'settings-security',
              title: 'Security Settings',
              icon: 'solar:shield-check-linear',
              href: '/admin/settings/security',
            },
            {
              id: 'settings-sso',
              title: 'Single Sign-On',
              icon: 'solar:key-linear',
              href: '/admin/settings/sso',
            },
            {
              id: 'settings-customization',
              title: 'Customization',
              icon: 'solar:palette-linear',
              href: '/admin/settings/customization',
            },
          ],
        },
      ],
      roles: ['ROLE_ADMIN'],
    });
  }

  if (showSystemItems) {
    baseGroups.push({
      id: 'system',
      title: 'System',
      items: [
        {
          id: 'help',
          title: 'Help & FAQ',
          icon: 'ph:question',
          href: '/help/faq',
        },
        {
          id: 'github',
          title: /* @wc-ignore */ 'GitHub',
          icon: 'ph:github-logo',
          href: `https://github.com/${GITHUB.REPO_OWNER}/${GITHUB.REPO_NAME}`,
        },
      ],
    });
  }

  return [...baseGroups, ...customGroups];
};

export const createNavMainFromAppSidebar = (
  groups: AppSidebarGroup[],
  config?: SidebarConfig,
): NavMainItem[] => {
  const {
    showAdmin = false,
    showSystemItems = true,
    showUploadItem = false,
    showUserItems = false,
  } = config || {};

  return groups
    .filter((group) => {
      if (group.id === 'admin' && !showAdmin) return false;
      if (group.id === 'system' && !showSystemItems) return false;
      return true;
    })
    .flatMap((group) =>
      group.items
        .filter((item) => {
          if (item.id === 'upload' && !showUploadItem) return false;
          if (item.id === 'tags' && !showUserItems) return false;
          return !item.hidden;
        })
        .map((item) => ({
          title: item.title,
          url: item.href || '#',
          icon: Icon,
          iconName: item.icon,
          isActive: false,
          items:
            item.children?.map((child) => ({
              title: child.title,
              url: child.href || '#',
            })) ?? [],
        })),
    );
};

export const createSidebarData = (config?: SidebarConfig): SidebarData => {
  const appSidebarGroups = createAppSidebarItems({
    showAdmin: config?.showAdmin,
    showSystemItems: config?.showSystemItems,
    showUploadItem: config?.showUploadItem,
    showUserItems: config?.showUserItems,
  });

  return {
    navMain: createNavMainFromAppSidebar(appSidebarGroups, config),
  };
};
