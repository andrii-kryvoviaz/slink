import { page } from '$app/state';

import type { PublicSettings } from '@slink/lib/settings/Type/GlobalSettings';

const settings = (): PublicSettings | null | undefined =>
  page.data.globalSettings;

export const features = {
  get licensing() {
    return Boolean(settings()?.media?.enableLicensing);
  },
  get publicOnly() {
    return Boolean(settings()?.media?.allowOnlyPublicMedia);
  },
  get formats() {
    return settings()?.media?.formats ?? [];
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
