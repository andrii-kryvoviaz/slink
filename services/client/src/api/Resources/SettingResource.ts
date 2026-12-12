import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';
import type { SettingRequest } from '@slink/api/Request/SettingRequest';
import { global, partial } from '@slink/api/Response/Setting/SettingsResponse';

import {
  type SettingCategory,
  type SettingCategoryData,
  visible,
} from '@slink/lib/settings/Type/GlobalSettings';

const logo = z.object({ url: z.string() });

export class SettingResource extends AbstractResource {
  public getGlobalSettings() {
    return this.get('/settings/global', { response: global });
  }

  public getPublicSettings() {
    return this.get('/settings/public', { response: visible });
  }

  public getSettings(request: SettingRequest) {
    return this.get('/settings', { response: partial, query: request });
  }

  public uploadCustomizationLogo(file: File) {
    const body = new FormData();
    body.append('file', file);

    return this.post('/settings/customization/logo', { response: logo, body });
  }

  public async updateSettings(
    category: SettingCategory,
    settings: Partial<SettingCategoryData>,
  ): Promise<void> {
    await this.post('/settings', {
      json: { category, settings },
    });
  }
}
