import type { Reader } from '@slink/lib/state/core/operation/types';

import { Late, timing, within } from '@slink/utils/async/late';

export type Options = {
  readonly after?: number;
  readonly minimum?: number;
  readonly late?: boolean;
};

export type Deferred = { readonly late: boolean };

class Delay {
  private _late = $state(false);
  private _since = 0;
  private _release?: ReturnType<typeof setTimeout>;
  private readonly _loads = new Set<object>();
  private readonly _after: number;
  private readonly _minimum: number;

  constructor(after: number, minimum: number, late: boolean) {
    this._after = after;
    this._minimum = minimum;
    if (late) this._raise();
  }

  get late() {
    return this._late;
  }

  async track<Value>(
    promise: Promise<Value>,
    signal: AbortSignal,
  ): Promise<Value> {
    const load = {};
    this._loads.add(load);
    clearTimeout(this._release);
    const settle = () => this._settle(load);
    signal.addEventListener('abort', settle, { once: true });
    try {
      const result = await within(promise, this._after);
      if (!(result instanceof Late)) return result;
      if (this._loads.has(load)) this._raise();
      return await result.promise;
    } finally {
      signal.removeEventListener('abort', settle);
      settle();
    }
  }

  private _raise() {
    if (this._late) return;
    this._late = true;
    this._since = Date.now();
  }

  private _settle(load: object) {
    if (!this._loads.delete(load)) return;
    if (this._loads.size > 0 || !this._late) return;
    const remaining = this._minimum - (Date.now() - this._since);
    if (remaining <= 0) {
      this._late = false;
      return;
    }
    this._release = setTimeout(() => {
      this._late = false;
    }, remaining);
  }
}

export function defer<Key, Value>({
  after = timing.after,
  minimum = timing.minimum,
  late = false,
}: Options = {}): Reader<Key, Value, Deferred> {
  const delay = new Delay(after, minimum, late);
  return {
    stage: 'request',
    group: 'defer',
    state: {
      get late() {
        return delay.late;
      },
    },
    wrap: (next) => (call) => {
      if (call.value !== undefined) return next(call);
      return delay.track(next(call), call.signal);
    },
  };
}
