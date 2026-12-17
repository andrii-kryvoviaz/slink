import { ApiClient } from '@slink/api';

import type { StorageUsageResponse } from '@slink/api/Resources/StorageResource';

import { context, use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { type Read, resource } from '@slink/lib/state/core/resource.svelte';

import { withMinDuration } from '@slink/utils/time/withMinDuration';
import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

const timing = { minimum: 500 } as const;
export const Usage = context<() => Read<StorageUsageResponse | null>>();

export function usage() {
  return resource(
    () => undefined,
    async () => (await ApiClient.storage.getUsage()) ?? null,
  );
}

export class Storage {
  private readonly read = use(Usage);
  private get listing() {
    return this.read();
  }
  readonly clear = mutation(
    () => withMinDuration(ApiClient.storage.clearCache(), timing.minimum),
    {
      success: async (value) => {
        const outcome = await this.listing.refresh();
        if (!this.clear.active || outcome.kind === 'cancelled') return;
        toast.success(value.message);
      },
      error: (cause) =>
        printErrorsAsToastMessage(cause instanceof Error ? cause : undefined),
    },
  );
  get usage() {
    return this.listing.value ?? null;
  }
  get isEmpty() {
    return this.usage === null;
  }
  get isDisabled() {
    return this.listing.ready && this.usage === null;
  }
  get isLoading() {
    return this.listing.pending;
  }
  get hasError() {
    return this.listing.failed;
  }
  get error() {
    return this.listing.error;
  }
  public formatBytes(bytes: number): string {
    if (bytes === 0) return '0 B';

    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));

    return `${parseFloat((bytes / Math.pow(k, i)).toFixed(1))} ${sizes[i]}`;
  }
}
