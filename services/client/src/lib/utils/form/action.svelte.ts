import { onMount } from 'svelte';

import type { ActionResult, SubmitFunction } from '$app/forms';

import type { ErrorList } from '@slink/api/Exceptions';

import { command, mutation } from '@slink/lib/state/core/mutation.svelte';
import { success } from '@slink/lib/state/core/operation';

type Data = Record<string, unknown>;
type Feedback = Data & { errors?: ErrorList };
type Options<S extends Feedback, F extends Feedback> = {
  reset?: boolean;
  initial?: () => S | F | null | undefined;
  fallback?: () => string;
  start?: () => void;
  success?: (data: S) => void | Promise<void>;
  failure?: (data: F) => void | Promise<void>;
};

export function action<
  S extends Feedback = Feedback,
  F extends Feedback = Feedback,
>(options: Options<S, F> = {}) {
  let pending = $state(false);
  let error = $state.raw<F>();
  let submitted = $state(false);
  const settle = mutation(
    ({ update }: { result: ActionResult<S, F>; update: () => Promise<void> }) =>
      update(),
  ).pipe(
    success(async (_value, { result }) => {
      if (result.type === 'success' && result.data)
        await options.success?.(result.data);
      if (result.type === 'failure' && result.data) {
        error = result.data;
        await options.failure?.(result.data);
      }
    }),
  );
  $effect(() => settle.close);
  onMount(() => {
    const seed = options.initial?.();
    if (!seed) return;
    if (seed.errors) void options.failure?.(seed as F);
    else void options.success?.(seed as S);
  });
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
