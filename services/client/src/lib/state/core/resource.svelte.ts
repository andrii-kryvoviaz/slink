import { watch } from 'runed';
import { untrack } from 'svelte';

import { createSubscriber } from 'svelte/reactivity';

import { same } from '@slink/utils/object/same';

type State<V> =
  | { phase: 'idle'; value?: V }
  | { phase: 'loading'; value?: V }
  | { phase: 'ready'; value: V }
  | { phase: 'failed'; value?: V; error: unknown };

type Fetch<V, K> = (signal: AbortSignal, key: K) => Promise<V>;

function settle<V>(value: V | undefined): State<V> {
  if (value === undefined) return { phase: 'idle' };
  return { phase: 'ready', value };
}

export class Resource<V, K = undefined> {
  private state = $state.raw<State<V>>({ phase: 'idle' });
  private controller?: AbortController;
  private readonly key?: () => K;
  private readonly fetch: Fetch<V, K>;
  private last?: K;
  private readonly subscribe = createSubscriber(() => {
    if (this.state.phase === 'idle') void this.run();
    const stop = this.follow();
    return () => {
      stop();
      this.stop();
    };
  });

  constructor(fetch: (signal: AbortSignal) => Promise<V>, initial?: V);
  constructor(key: () => K, fetch: Fetch<V, K>, initial?: V);
  constructor(
    first: (() => K) | ((signal: AbortSignal) => Promise<V>),
    second?: Fetch<V, K> | V,
    third?: V,
  ) {
    let initial: V | undefined;
    if (typeof second === 'function') {
      const key = first as () => K;
      this.key = key;
      this.fetch = second as Fetch<V, K>;
      this.last = untrack(key);
      initial = third;
    } else {
      this.fetch = first as Fetch<V, K>;
      initial = second;
    }
    if (initial !== undefined) this.state = { phase: 'ready', value: initial };
  }

  static all(
    resources: readonly Pick<
      Resource<unknown>,
      'loading' | 'failed' | 'error' | 'run'
    >[],
  ) {
    return {
      get loading() {
        return resources.some((resource) => resource.loading);
      },
      get error() {
        return resources.find((resource) => resource.failed)?.error;
      },
      run: () => Promise.all(resources.map((resource) => resource.run())),
    };
  }

  get value() {
    this.subscribe();
    return this.state.value;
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

  run = async () => {
    this.controller?.abort();
    const controller = new AbortController();
    this.controller = controller;
    const { value } = this.state;
    const key = this.key ? untrack(this.key) : (undefined as K);
    this.last = key;
    this.state = { phase: 'loading', value };
    try {
      const next = await this.fetch(controller.signal, key);
      if (controller.signal.aborted) return;
      this.state = { phase: 'ready', value: next };
    } catch (error) {
      if (controller.signal.aborted) return;
      this.state = { phase: 'failed', value, error };
    }
  };

  stop = () => {
    if (this.state.phase !== 'loading') return;
    this.controller?.abort();
    this.state = settle(this.state.value);
  };

  private follow() {
    const { key } = this;
    if (!key) return () => {};
    return $effect.root(() => {
      watch(key, (next) => {
        if (!same(next, this.last)) void this.run();
      });
    });
  }
}
