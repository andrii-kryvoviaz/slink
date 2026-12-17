import { ApiClient } from '@slink/api';

import { invalidate } from '$app/navigation';
import { page } from '$app/state';

import { ValidationException } from '@slink/api/Exceptions';

import type {
  SettingCategory,
  SettingCategoryData,
} from '@slink/lib/settings/Type/GlobalSettings';
import { mutation } from '@slink/lib/state/core/mutation.svelte';

import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

type Change = { category: SettingCategory; data: SettingCategoryData };

export class Save {
  readonly update = mutation(
    ({ category, data }: Change) =>
      ApiClient.setting.updateSettings(category, data),
    {
      key: ({ category }) => category,
      success: async (_value, { category }) => {
        await invalidate('app:settings').catch((error: unknown) => {
          if (this.update.active && error instanceof Error)
            printErrorsAsToastMessage(error);
        });
        if (
          this.update.active &&
          category === 'customization' &&
          page.url.pathname === '/admin/settings/customization'
        )
          window.location.reload();
      },
      error: (error) => {
        if (error instanceof ValidationException) return;
        if (error instanceof Error) printErrorsAsToastMessage(error);
      },
    },
  );
}
