import { page } from '$app/state';

import type { PublicSettings } from '@slink/lib/settings/Type/GlobalSettings';

const settings = (): PublicSettings | null | undefined =>
  page.data.globalSettings;

export const features = {
  get licensing() {
    return Boolean(settings()?.image?.enableLicensing);
  },
  get publicOnly() {
    return Boolean(settings()?.image?.allowOnlyPublicImages);
  },
  get guestUploads() {
    return Boolean(settings()?.access?.allowGuestUploads);
  },
  get anonymous() {
    return Boolean(settings()?.access?.allowUnauthenticatedAccess);
  },
  get localAuth() {
    return settings()?.user?.localAuthEnabled !== false;
  },
  get registration() {
    return features.localAuth && Boolean(settings()?.user?.allowRegistration);
  },
  get demo() {
    return settings()?.demo ?? null;
  },
};
