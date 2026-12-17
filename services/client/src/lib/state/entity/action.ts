import { onDestroy } from 'svelte';

import { mutation } from '@slink/lib/state/core/mutation.svelte';

type Step = {
  target: string;
  command: (id: string) => Promise<unknown>;
  error: (cause: unknown) => void;
};

export function action(id: () => string) {
  const run = mutation(({ target, command }: Step) => command(target), {
    key: ({ target }) => target,
    error: (cause, { target, error }) => {
      if (id() === target) error(cause);
    },
  });
  onDestroy(run.close);
  return async (
    command: Step['command'],
    error: Step['error'],
  ): Promise<boolean> => {
    const target = id();
    try {
      await run({ target, command, error });
      return id() === target;
    } catch {
      return false;
    }
  };
}
