import { ValidationException } from '@slink/api/Exceptions';

import { command, mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, success } from '@slink/lib/state/core/operation';
import { printErrorsAsToastMessage } from '@slink/lib/utils/ui/printErrorsAsToastMessage';

export function submission<Args extends unknown[], Value>(
  action: (...args: Args) => Promise<Value>,
  options: {
    success: (value: NoInfer<Value>) => void | Promise<void>;
    failure?: (error: Error | undefined) => void;
  },
) {
  let errors = $state.raw<Record<string, string>>({});
  const submit = mutation((args: Args) => action(...args)).pipe(
    success(options.success),
    failure((cause) => {
      if (cause instanceof ValidationException) {
        errors = cause.fields;
      } else {
        const report = options.failure ?? printErrorsAsToastMessage;
        report(cause instanceof Error ? cause : undefined);
      }
    }),
  );
  $effect(() => submit.close);
  const run = async (...args: Args) => {
    if (!submit.active || submit.pending) return;
    errors = {};
    try {
      await submit(args);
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
