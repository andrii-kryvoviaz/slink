import { watch } from 'runed';
import { untrack } from 'svelte';

import { createSubscriber } from 'svelte/reactivity';

import { initializing } from '@slink/lib/state/scope';

import { same } from '@slink/utils/object/same';

type State<V> =
  | { phase: 'idle'; value?: V }
  | { phase: 'loading'; value?: V }
  | { phase: 'ready'; value: V }
  | { phase: 'failed'; value?: V; error: unknown };

export type Outcome<V> =
  | { kind: 'success'; value: V }
  | { kind: 'failure'; error: unknown }
  | { kind: 'cancelled' };

function settle<V>(value: V | undefined): State<V> {
  if (value === undefined) return { phase: 'idle' };
  return { phase: 'ready', value };
}

export class Operation<V> {
  private state = $state.raw<State<V>>({ phase: 'idle' });
  private controller?: AbortController;

  constructor(initial?: V) {
    if (initial !== undefined) this.state = { phase: 'ready', value: initial };
  }

  get idle() {
    return this.state.phase === 'idle';
  }

  get data() {
    return this.state.value;
  }

  reset() {
    this.controller?.abort();
    this.state = { phase: 'idle' };
  }

  get loading() {
    return this.state.phase === 'loading';
  }

  get ready() {
    return this.state.phase === 'ready';
  }

  get failed() {
    return this.state.phase === 'failed';
  }

  get error() {
    if (this.state.phase === 'failed') return this.state.error;
  }

  execute = (fetch: (signal: AbortSignal) => Promise<V>): Promise<Outcome<V>> =>
    untrack(() => {
      this.controller?.abort();
      const controller = new AbortController();
      this.controller = controller;
      const { value } = this.state;
      this.state = { phase: 'loading', value };
      return new Promise<Outcome<V>>((resolve) => {
        const cancel = () => resolve({ kind: 'cancelled' });
        controller.signal.addEventListener('abort', cancel, { once: true });
        void (async () => {
          try {
            const next = await fetch(controller.signal);
            if (controller.signal.aborted) return;
            this.state = { phase: 'ready', value: next };
            resolve({ kind: 'success', value: next });
          } catch (cause) {
            if (controller.signal.aborted) return;
            this.state = { phase: 'failed', value, error: cause };
            resolve({ kind: 'failure', error: cause });
          } finally {
            controller.signal.removeEventListener('abort', cancel);
          }
        })();
      });
    });

  stop = () =>
    untrack(() => {
      if (this.state.phase !== 'loading') return;
      this.controller?.abort();
      this.state = settle(this.state.value);
    });
}

export function resource<K, V>(
  key: () => K,
  fetch: (signal: AbortSignal, key: K) => Promise<V>,
  initial?: V,
) {
  const operation = new Operation<V>(initial);
  let last = untrack(key);
  let closed = false;
  let detach: (() => void) | undefined;
  const run = () =>
    untrack((): Promise<Outcome<V>> => {
      if (closed) return Promise.resolve({ kind: 'cancelled' });
      const next = key();
      last = next;
      return operation.execute((signal) => fetch(signal, next));
    });
  const subscribe = createSubscriber(() => {
    if (closed) return;
    if (operation.idle) void run();
    detach = $effect.root(() => {
      watch(key, (next) => {
        if (!same(next, last)) void run();
      });
    });
    return () => {
      detach?.();
      detach = undefined;
      operation.stop();
    };
  });
  initializing()?.close(() => {
    closed = true;
    detach?.();
    detach = undefined;
    operation.stop();
  });
  return {
    get value() {
      subscribe();
      return operation.data;
    },
    get loading() {
      return operation.loading && operation.data === undefined;
    },
    get refreshing() {
      return operation.loading && operation.data !== undefined;
    },
    get pending() {
      return operation.loading;
    },
    get ready() {
      return operation.ready;
    },
    get failed() {
      return operation.failed;
    },
    get error() {
      return operation.error;
    },
    run,
    refresh: run,
    stop: operation.stop,
    reset: () => operation.reset(),
  };
}

export type Read<V> = ReturnType<typeof resource<unknown, V>>;

export function all(
  resources: readonly Pick<Read<unknown>, 'pending' | 'error' | 'run'>[],
) {
  return {
    get loading() {
      return resources.some((resource) => resource.pending);
    },
    get error() {
      return resources.find((resource) => resource.error !== undefined)?.error;
    },
    run: () => Promise.all(resources.map((resource) => resource.run())),
  };
}
