import { z } from 'zod';

import { access } from '@slink/lib/settings/Type/AccessSettings';
import { customization } from '@slink/lib/settings/Type/CustomizationSettings';
import { demo } from '@slink/lib/settings/Type/DemoSettings';
import { image } from '@slink/lib/settings/Type/ImageSettings';
import { media } from '@slink/lib/settings/Type/MediaSettings';
import { share } from '@slink/lib/settings/Type/ShareSettings';
import { storage } from '@slink/lib/settings/Type/StorageSettings';
import { user } from '@slink/lib/settings/Type/UserSettings';

export const settings = z.object({
  storage,
  user,
  image,
  media,
  access,
  share,
  demo,
  customization,
});

export const visible = z.object({
  user: user
    .pick({
      allowRegistration: true,
      localAuthEnabled: true,
      autoRedirectProviderId: true,
    })
    .nullable(),
  image: image.pick({ stripExifMetadata: true }).nullable(),
  media: media
    .pick({
      maxSize: true,
      chunkSize: true,
      allowOnlyPublicMedia: true,
      enableLicensing: true,
      allowedMimeTypes: true,
      allowedFormatLabels: true,
      formats: true,
    })
    .nullable(),
  access: access.nullable(),
  share: share.nullable(),
  demo: demo
    .pick({ enabled: true, demoUsername: true, demoPassword: true })
    .nullable(),
  customization: customization.nullable(),
});

export type PublicSettings = z.infer<typeof visible>;
export type GlobalSettings = z.infer<typeof settings>;
export type SettingCategory = keyof GlobalSettings;
export type SettingCategoryData = GlobalSettings[SettingCategory];
