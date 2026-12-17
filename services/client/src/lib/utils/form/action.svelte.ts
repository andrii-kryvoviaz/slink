import type { ActionResult, SubmitFunction } from '$app/forms';

import type { ErrorList } from '@slink/api/Exceptions';

import { command, mutation } from '@slink/lib/state/core/mutation.svelte';

type Data = Record<string, unknown>;
type Feedback = Data & { errors?: ErrorList };
type Options<S extends Data, F extends Feedback> = {
  reset?: boolean;
  initial?: () => F | null | undefined;
  fallback?: () => string;
  start?: () => void;
  success?: (data: S) => void | Promise<void>;
  failure?: (data: F) => void | Promise<void>;
};

export function action<S extends Data = Data, F extends Feedback = Feedback>(
  options: Options<S, F> = {},
) {
  let pending = $state(false);
  let error = $state.raw<F>();
  let submitted = $state(false);
  const settle = mutation(
    ({ update }: { result: ActionResult<S, F>; update: () => Promise<void> }) =>
      update(),
    {
      success: async (_value, { result }) => {
        if (result.type === 'success' && result.data)
          await options.success?.(result.data);
        if (result.type === 'failure' && result.data) {
          error = result.data;
          await options.failure?.(result.data);
        }
      },
    },
  );
  $effect(() => settle.close);
  const feedback = () => (submitted ? error : options.initial?.());
  const submit: SubmitFunction<S, F> = ({ cancel }) => {
    if (pending) {
      cancel();
      return;
    }
    pending = true;
    submitted = true;
    error = undefined;
    options.start?.();
    return async ({ result, update }) => {
      try {
        await settle({
          result,
          update: () => update({ reset: options.reset }),
        });
      } catch (cause) {
        if (settle.active) throw cause;
      } finally {
        pending = false;
      }
    };
  };
  return command(submit, {
    get pending() {
      return pending;
    },
    get errors(): ErrorList {
      return feedback()?.errors ?? {};
    },
    get message() {
      const current = feedback();
      const message = current?.errors?.message;
      if (typeof message === 'string') return message;
      if (current?.errors) return options.fallback?.() ?? null;
      return null;
    },
  });
}
