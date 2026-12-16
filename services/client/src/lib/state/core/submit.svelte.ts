import { onDestroy } from 'svelte';

import { ValidationException } from '@slink/api/Exceptions';

import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { printErrorsAsToastMessage } from '@slink/lib/utils/ui/printErrorsAsToastMessage';

export function submission<Args extends unknown[], Value>(
  action: (...args: Args) => Promise<Value>,
  options: {
    success: (value: NoInfer<Value>) => void | Promise<void>;
    failure?: (error: Error | undefined) => void;
    active?: () => boolean;
    key?: () => unknown;
  },
) {
  let errors = $state.raw<Record<string, string>>({});
  let revision = $state(Symbol());
  const active = $derived(options.active?.() ?? true);
  const identity = $derived(options.key?.());
  let mounted = true;
  onDestroy(() => {
    mounted = false;
    command.close();
  });
  const valid = (version: symbol, key: unknown) =>
    mounted && version === revision && key === identity && active;
  const command = mutation(
    (_signal: AbortSignal, version: symbol, key: unknown, ...args: Args) => {
      if (!valid(version, key))
        return Promise.reject(
          new DOMException('Submission closed', 'AbortError'),
        );
      return action(...args);
    },
    {
      key: (...metadata) => metadata[0],
      success: async (value, ...metadata) => {
        if (valid(metadata[0], metadata[1])) await options.success(value);
      },
      error: (cause, ...metadata) => {
        if (!valid(metadata[0], metadata[1])) return;
        if (cause instanceof ValidationException) {
          errors = Object.fromEntries(
            cause.violations.map(({ property, message }) => [
              property,
              message,
            ]),
          );
        } else {
          const failure = options.failure ?? printErrorsAsToastMessage;
          failure(cause instanceof Error ? cause : undefined);
        }
      },
    },
  );
  const reset = () => {
    revision = Symbol();
    errors = {};
  };
  $effect(() => {
    active;
    identity;
    reset();
  });
  const run = async (...args: Args) => {
    if (!mounted || !active || command.has(revision)) return;
    errors = {};
    try {
      await command(revision, identity, ...args);
    } catch {}
  };
  const submit = Object.assign(run, { pending: false, errors });
  return Object.defineProperties(submit, {
    pending: { get: () => command.has(revision) },
    errors: { get: () => errors },
  });
}
