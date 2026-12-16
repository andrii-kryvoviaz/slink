import { untrack } from 'svelte';

import { SvelteMap } from 'svelte/reactivity';

import { signal as scope } from '@slink/lib/state';

type Options<A extends unknown[], V> = {
  signal?: AbortSignal;
  success?: (value: V, ...args: A) => void | Promise<void>;
  error?: (cause: unknown, ...args: A) => void | Promise<void>;
};

export function mutation<A extends unknown[], V, K = undefined>(
  action: (signal: AbortSignal, ...args: A) => Promise<V>,
  options: NoInfer<Options<A, V>> & {
    key?: (...args: A) => K;
    keys?: (...args: A) => readonly K[];
  } = {},
) {
  let active = true;
  let failure = $state.raw<unknown>();
  const controller = new AbortController();
  const signal = AbortSignal.any([
    controller.signal,
    options.signal ?? scope(),
  ]);
  const pending = new SvelteMap<K | undefined, number>();
  const queues = new Map<K | undefined, Promise<unknown>>();
  const cancelled = () =>
    new DOMException('Mutation owner closed', 'AbortError');

  const execute = async (args: A): Promise<V> => {
    if (!active || signal.aborted) throw cancelled();
    let abort: (() => void) | undefined;
    try {
      failure = undefined;
      const stopped = new Promise<never>((_, reject) => {
        abort = () => reject(cancelled());
        signal.addEventListener('abort', abort, { once: true });
      });
      const value = await Promise.race([action(signal, ...args), stopped]);
      if (!active || signal.aborted) throw cancelled();
      await options.success?.(value, ...args);
      if (!active || signal.aborted) throw cancelled();
      return value;
    } catch (cause) {
      if (active && !signal.aborted) {
        failure = cause;
        await options.error?.(cause, ...args);
      }
      throw cause;
    } finally {
      if (abort) signal.removeEventListener('abort', abort);
    }
  };

  const run = (...args: A): Promise<V> =>
    untrack(() => {
      if (!active || signal.aborted) {
        const stopped = Promise.reject<V>(cancelled());
        void stopped.catch(() => {});
        return stopped;
      }
      const keys = new Set<K | undefined>(
        options.keys?.(...args) ?? [options.key?.(...args)],
      );
      for (const key of keys) pending.set(key, (pending.get(key) ?? 0) + 1);
      const previous = Promise.all(
        [...keys].map((key) => queues.get(key)?.catch(() => {})),
      );
      const result = previous.then(() => execute(args));
      const settled = result.finally(() => {
        for (const key of keys) {
          const count = (pending.get(key) ?? 1) - 1;
          if (count === 0) pending.delete(key);
          else pending.set(key, count);
          if (queues.get(key) === settled) queues.delete(key);
        }
      });
      for (const key of keys) queues.set(key, settled);
      void settled.catch(() => {});
      return settled;
    });

  const properties: {
    pending: boolean;
    error: unknown;
    active: boolean;
    has: (key: K) => boolean;
    close: () => void;
  } = {
    pending: false,
    error: undefined,
    active: true,
    has: (key: K) => pending.has(key),
    close() {
      active = false;
      controller.abort();
    },
  };
  const command = Object.assign(run, properties);
  return Object.defineProperties(command, {
    pending: { get: () => pending.size > 0 },
    error: { get: () => failure },
    active: { get: () => active && !signal.aborted },
  });
}
