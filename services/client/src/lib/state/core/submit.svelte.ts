import { ValidationException } from '@slink/api/Exceptions';

import { command, mutation } from '@slink/lib/state/core/mutation.svelte';
import { printErrorsAsToastMessage } from '@slink/lib/utils/ui/printErrorsAsToastMessage';

export function submission<Args extends unknown[], Value>(
  action: (...args: Args) => Promise<Value>,
  options: {
    success: (value: NoInfer<Value>) => void | Promise<void>;
    failure?: (error: Error | undefined) => void;
  },
) {
  let errors = $state.raw<Record<string, string>>({});
  const submit = mutation(({ args }: { args: Args }) => action(...args), {
    success: options.success,
    error: (cause) => {
      if (cause instanceof ValidationException) {
        errors = cause.fields;
      } else {
        const failure = options.failure ?? printErrorsAsToastMessage;
        failure(cause instanceof Error ? cause : undefined);
      }
    },
  });
  $effect(() => submit.close);
  const run = async (...args: Args) => {
    if (!submit.active || submit.pending) return;
    errors = {};
    try {
      await submit({ args });
    } catch {}
  };
  return command(run, {
    get pending() {
      return submit.pending;
    },
    get errors() {
      return errors;
    },
  });
}
