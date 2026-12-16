import { ApiClient } from '@slink/api';

import { invalidate } from '$app/navigation';
import { page } from '$app/state';

import { ValidationException } from '@slink/api/Exceptions';

import type {
  GlobalSettings,
  SettingCategory,
  SettingCategoryData,
} from '@slink/lib/settings/Type/GlobalSettings';
import { signal } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { context, use } from '@slink/lib/state/use';

import { withMinDuration } from '@slink/utils/time/withMinDuration';
import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

export const Initial = context<GlobalSettings>();

const timing = { minimum: 500 } as const;

export class Save {
  private readonly owner = signal();
  readonly update = mutation(
    (
      _signal: AbortSignal,
      category: SettingCategory,
      data: SettingCategoryData,
    ) => ApiClient.setting.updateSettings(category, data),
    {
      key: (category) => category,
      success: async (_value, category) => {
        await invalidate('app:settings');
        if (
          !this.owner.aborted &&
          category === 'customization' &&
          page.url.pathname === '/admin/settings/customization'
        )
          window.location.reload();
      },
      error: (cause, category) => {
        if (
          cause instanceof ValidationException &&
          page.url.pathname === `/admin/settings/${category}`
        )
          return;
        if (cause instanceof Error) printErrorsAsToastMessage(cause);
      },
    },
  );
  readonly clear = mutation(
    (_signal: AbortSignal) =>
      withMinDuration(ApiClient.storage.clearCache(), timing.minimum),
    {
      success: (value) => {
        toast.success(value.message);
      },
      error: (cause) =>
        printErrorsAsToastMessage(cause instanceof Error ? cause : undefined),
    },
  );
}

export class Settings {
  private readonly command = use(Save);
  private readonly value: GlobalSettings;
  private category = $state<SettingCategory | null>(null);
  private validation = $state<Record<string, string>>({});

  constructor() {
    this.value = $state(use(Initial));
  }

  get categoryBeingSaved() {
    return this.category;
  }
  get settings() {
    return this.value;
  }
  get errors() {
    return this.validation;
  }
  get error() {
    return this.command.update.error ?? null;
  }
  get isInitialized() {
    return true;
  }
  get isLoading() {
    return this.command.update.pending;
  }
  isLoadingCategory = (category: SettingCategory) =>
    this.command.update.has(category);

  handleSave = async ({ category }: { category: SettingCategory }) => {
    this.category = category;
    this.validation = {};
    try {
      await this.command.update(
        category,
        $state.snapshot(this.value[category]),
      );
    } catch (error) {
      if (!this.command.update.active) return;
      if (error instanceof ValidationException) {
        this.validation = Object.fromEntries(
          error.violations.map(({ property, message }) => [property, message]),
        );
      }
    }
  };
}
