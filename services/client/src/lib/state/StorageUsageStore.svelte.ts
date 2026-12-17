import { ApiClient } from '@slink/api';

import { invalidate } from '$app/navigation';

import { mutation } from '@slink/lib/state/core/mutation.svelte';
import {
  duration,
  failure,
  report,
  success,
} from '@slink/lib/state/core/operation';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

const timing = { minimum: 500 } as const;

export class Storage {
  readonly clear = mutation(() => ApiClient.storage.clearCache()).pipe(
    duration({ min: timing.minimum }),
    success(async (value) => {
      await invalidate('app:storage');
      toast.success(value.message);
    }),
    failure(report),
  );
}
