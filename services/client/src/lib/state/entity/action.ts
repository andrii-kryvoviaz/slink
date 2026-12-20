import { onDestroy } from 'svelte';

import { command, mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, key, report } from '@slink/lib/state/core/operation';

type Report = (cause: unknown) => void;

type Step = {
  target: string;
  send: (id: string) => Promise<unknown>;
  error: Report;
};

type Command<Input> = ((input: Input) => Promise<unknown>) & {
  has(id: string): boolean;
};

export function action(id: () => string, error: Report = report) {
  const run = mutation(({ target, send }: Step) => send(target)).pipe(
    key(({ target }) => target),
    failure((cause, { target, error }) => {
      if (id() === target) error(cause);
    }),
  );
  onDestroy(run.close);
  return <Rest extends object, Args extends unknown[]>(
    send: Command<NoInfer<Rest> & { id: string }>,
    rest: (...args: Args) => Rest,
    reporter: Report = error,
  ) =>
    command(
      async (...args: Args): Promise<boolean> => {
        const target = id();
        const input = rest(...args);
        try {
          await run({
            target,
            send: (id) => send({ ...input, id }),
            error: reporter,
          });
          return id() === target;
        } catch {
          return false;
        }
      },
      {
        get pending() {
          return send.has(id());
        },
      },
    );
}
