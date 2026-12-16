import { page } from '$app/state';

export const customization = {
  get siteName() {
    return page.data.globalSettings?.customization?.siteName || 'Slink';
  },
  get siteDescription() {
    return (
      page.data.globalSettings?.customization?.siteDescription ||
      'Fast and secure image sharing service'
    );
  },
  get logoUrl() {
    return page.data.globalSettings?.customization?.logoUrl || '/favicon.svg';
  },
  get appleTouchIconUrl() {
    return (
      page.data.globalSettings?.customization?.logoUrl ||
      '/icons/icon-192x192.png'
    );
  },
};
