import { untrack } from 'svelte';

import { SvelteMap } from 'svelte/reactivity';

import * as scope from '@slink/lib/state/scope';

export type Payload<Input extends object> = Input & { signal: AbortSignal };
type Keys<Input> = Input extends object ? keyof Input : never;
type Args<Input extends object> = [Keys<Input>] extends [never]
  ? []
  : [input: Input & { signal?: never }];
type Options<Input extends object, V, K> = {
  success?: (
    value: NoInfer<V>,
    payload: NoInfer<Input>,
  ) => void | Promise<void>;
  error?: (cause: unknown, payload: NoInfer<Input>) => void | Promise<void>;
  key?: (payload: NoInfer<Input>) => K;
  keys?: (payload: NoInfer<Input>) => readonly K[];
};
type State<K> = {
  readonly pending: boolean;
  readonly error: unknown;
  readonly active: boolean;
  has: (key: K) => boolean;
  close: () => void;
};

export function command<
  Run extends (...args: never[]) => unknown,
  State extends object,
>(run: Run, state: State): Run & State;
export function command(run: object, state: object) {
  return Object.defineProperties(run, Object.getOwnPropertyDescriptors(state));
}

export function adapt<Args extends unknown[], Input, Result, Key>(
  run: ((input: Input) => Promise<Result>) & State<Key>,
  input: (...args: Args) => Input,
) {
  return command((...args: Args) => run(input(...args)), {
    get pending() {
      return run.pending;
    },
    get error() {
      return run.error;
    },
    get active() {
      return run.active;
    },
    has: run.has,
    close: run.close,
  });
}

export function mutation<Input extends object, V, K = undefined>(
  action: (payload: Payload<Input>) => Promise<V>,
  options?: Options<Input, V, K>,
): ((...args: Args<Input>) => Promise<V>) & State<K>;
export function mutation<Input extends object, V, K = undefined>(
  action: (payload: Payload<Input>) => Promise<V>,
  options: Options<Input, V, K> = {},
) {
  let failure = $state.raw<unknown>();
  const owner = scope.initializing();
  const signal = scope.signal();
  const controller = new AbortController();
  const closed = AbortSignal.any([controller.signal, signal]);
  const pending = new SvelteMap<K | undefined, number>();
  const queues = new Map<K | undefined, Promise<unknown>>();
  const cancelled = () =>
    new DOMException('Mutation owner closed', 'AbortError');

  const send = async (payload: Payload<Input>, previous: Promise<unknown>) => {
    await previous;
    if (signal.aborted) throw cancelled();
    failure = undefined;
    return action(payload);
  };

  const settle = async (
    payload: Payload<Input>,
    write: Promise<V>,
  ): Promise<V> => {
    let abort: (() => void) | undefined;
    try {
      const stopped = new Promise<never>((_, reject) => {
        abort = () => reject(cancelled());
        closed.addEventListener('abort', abort, { once: true });
      });
      const value = await Promise.race([write, stopped]);
      if (closed.aborted) throw cancelled();
      await options.success?.(value, payload);
      if (closed.aborted) throw cancelled();
      return value;
    } catch (cause) {
      if (!closed.aborted) {
        failure = cause;
        await options.error?.(cause, payload);
      }
      throw cause;
    } finally {
      if (abort) closed.removeEventListener('abort', abort);
    }
  };

  const run = (input: Input & { signal?: never }): Promise<V> =>
    untrack(() => {
      if (closed.aborted) {
        const stopped = Promise.reject<V>(cancelled());
        void stopped.catch(() => {});
        return stopped;
      }
      const payload = { ...input, signal };
      Object.defineProperty(payload, 'signal', { enumerable: false });
      const keys = new Set<K | undefined>(
        options.keys?.(payload) ?? [options.key?.(payload)],
      );
      for (const key of keys) pending.set(key, (pending.get(key) ?? 0) + 1);
      const previous = Promise.all([...keys].map((key) => queues.get(key)));
      const write = send(payload, previous);
      const settled = settle(payload, write).finally(() => {
        for (const key of keys) {
          const count = (pending.get(key) ?? 1) - 1;
          if (count === 0) pending.delete(key);
          else pending.set(key, count);
        }
      });
      const entry = Promise.allSettled([write, settled]);
      for (const key of keys) queues.set(key, entry);
      void entry.then(() => {
        for (const key of keys) {
          if (queues.get(key) === entry) queues.delete(key);
        }
      });
      void settled.catch(() => {});
      return settled;
    });

  const close = () => controller.abort();
  owner?.close(close);
  return command(run, {
    get pending() {
      return pending.size > 0;
    },
    get error() {
      return failure;
    },
    get active() {
      return !closed.aborted;
    },
    has: (key: K) => pending.has(key),
    close,
  });
}
