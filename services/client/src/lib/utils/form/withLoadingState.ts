import type { ActionResult } from '$app/forms';

import { refresh } from '@slink/lib/routing/refresh';

type WithLoadingStateOptions = {
  reset?: boolean;
  invalidate?: boolean;
  onSubmit?: () => void;
  onSuccess?: (data: Record<string, unknown>) => void | Promise<void>;
  onError?: (data: Record<string, unknown>) => void | Promise<void>;
};

export function withLoadingState(
  loading: (value: boolean) => void,
  options: WithLoadingStateOptions = {},
) {
  return () => {
    loading(true);
    options.onSubmit?.();

    return async ({
      result,
      update,
    }: {
      result: ActionResult;
      update: (options?: { reset?: boolean }) => Promise<void>;
    }) => {
      loading(false);

      if (options.invalidate) {
        await refresh();
      }

      await update({ reset: options.reset });

      if (result.type === 'success') {
        await options.onSuccess?.(result.data ?? {});
      }

      if (result.type === 'failure') {
        await options.onError?.(result.data ?? {});
      }
    };
  };
}
