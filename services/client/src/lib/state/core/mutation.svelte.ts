import { untrack } from 'svelte';

import { SvelteMap } from 'svelte/reactivity';

import { queue } from '@slink/lib/state/core/operation';
import { link } from '@slink/lib/state/core/operation/link';
import type {
  Context,
  Keyed,
  Operation,
  Paced,
  Run,
} from '@slink/lib/state/core/operation/types';
import * as scope from '@slink/lib/state/scope';

type Single<Key> = Key extends readonly (infer Item)[] ? Item : Key;
type Guard<Input, Key, Pace> = [Pace] extends [never]
  ? unknown
  : [Input] extends [void]
    ? unknown
    : [Key] extends [undefined]
      ? 'add key() before pacing'
      : unknown;
type Step<Input, Value, Key, Pace> =
  Operation<Input, Value> | Keyed<Input, Key> | Paced<Input, Value, Pace>;

export type Mutation<Input, Value, Key = undefined> = {
  (input: Input): Promise<Value>;
  readonly pending: boolean;
  readonly error: unknown;
  readonly active: boolean;
  has(key: Single<Key>): boolean;
  cancel(): void;
  close(): void;
};

type Open<Input, Value> = Mutation<Input, Value> & {
  pipe<Key = undefined, Pace = never>(
    this: Guard<Input, Key, Pace>,
    ...steps: Step<Input, Value, Key, Pace>[]
  ): Mutation<Input, Value, Key>;
};

export function command<Base extends object, State extends object>(
  base: Base,
  state: State,
): Base & State;
export function command(base: object, state: object) {
  return Object.defineProperties(base, Object.getOwnPropertyDescriptors(state));
}

function list(key: unknown): readonly unknown[] {
  if (Array.isArray(key)) return [...new Set<unknown>(key)];
  return [key];
}

function compose<Input, Value>(
  steps: readonly Step<Input, Value, unknown, unknown>[],
  start: Run<Input, Value>,
) {
  const keys = steps.filter((step) => step.stage === 'key');
  if (keys.length > 1) throw new Error('A mutation takes one key operation.');
  const operations = steps.filter((step) => step.stage !== 'key');
  if (!operations.some(({ group }) => group === 'overlap'))
    operations.push(queue());
  const drops = operations.flatMap(({ drop }) => (drop ? [drop] : []));
  const chain = link(operations, start, 'mutation');
  return { by: keys.at(0)?.by, chain, drops };
}

export function mutation<Value, Input = void>(
  send: (input: Input, context: Context) => Value | Promise<Value>,
): Open<Input, Value> {
  let failure = $state.raw<unknown>();
  const owner = scope.initializing();
  const account = scope.signal();
  const controller = new AbortController();
  const closed = AbortSignal.any([controller.signal, account]);
  const pending = new SvelteMap<unknown, number>();
  const cancelled = () =>
    // @wc-ignore
    new DOMException('Mutation owner closed', 'AbortError');
  // @wc-ignore
  const dropped = new DOMException('Mutation call cancelled', 'AbortError');

  const start: Run<Input, Value> = async ({ input, signal }) => {
    if (account.aborted) throw cancelled();
    signal.throwIfAborted();
    failure = undefined;
    return send(input, { signal });
  };
  let { by, chain, drops } = compose<Input, Value>([], start);

  const count = (keys: readonly unknown[], change: number) => {
    for (const key of keys) {
      const total = (pending.get(key) ?? 0) + change;
      if (total === 0) pending.delete(key);
      else pending.set(key, total);
    }
  };

  const run = (input: Input): Promise<Value> =>
    untrack(() => {
      if (closed.aborted) {
        const stopped = Promise.reject<Value>(cancelled());
        void stopped.catch(() => {});
        return stopped;
      }
      const keys = list(by?.(input));
      count(keys, 1);
      const result = Promise.withResolvers<Value>();
      const stop = () => result.reject(cancelled());
      closed.addEventListener('abort', stop, { once: true });
      chain({ input, keys, closed, signal: account, acting: false }).then(
        result.resolve,
        (cause: unknown) => {
          if (!closed.aborted && cause !== dropped) failure = cause;
          result.reject(cause);
        },
      );
      const done = () => {
        closed.removeEventListener('abort', stop);
        count(keys, -1);
      };
      result.promise.then(done, done);
      return result.promise;
    });

  const cancel = () => {
    for (const drop of drops) drop(dropped);
  };
  const close = () => controller.abort();
  owner?.close(close);
  const bare = command(run, {
    get pending() {
      return pending.size > 0;
    },
    get error() {
      return failure;
    },
    get active() {
      return !closed.aborted;
    },
    has: (key: unknown) => pending.has(key),
    cancel,
    close,
  });
  return command(bare, {
    pipe(...steps: Step<Input, Value, unknown, unknown>[]) {
      ({ by, chain, drops } = compose(steps, start));
      return bare;
    },
  });
}
