import { page } from '$app/state';

import { account } from '@slink/lib/auth/account.svelte';

export class Exif {
  get metadataKept(): boolean {
    return !(page.data.uploadPolicy?.stripExif ?? true);
  }

  get canAdjustPreferences(): boolean {
    return account.signed;
  }

  get visible(): boolean {
    return this.metadataKept && !page.data.settings.banners.hideExifKeptNotice;
  }

  dismiss(): void {
    page.data.settings.banners.hideExifKeptNotice = true;
  }
}
