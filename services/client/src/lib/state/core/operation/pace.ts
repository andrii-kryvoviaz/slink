import type { Call, Paced, Run } from '@slink/lib/state/core/operation/types';
import type { Pacer } from '@slink/lib/utils/time/pace';
import * as pacing from '@slink/lib/utils/time/pace';

const pacers = {
  debounce: pacing.debounce,
  throttle: pacing.throttle,
} as const;

type Mode = keyof typeof pacers;

class Slot<Input, Value> {
  private _result = Promise.withResolvers<Value>();
  private _held = false;
  private readonly _pacer: Pacer<[Call<Input>]>;
  private readonly _next: Run<Input, Value>;
  readonly keys: readonly unknown[];

  constructor(
    keys: readonly unknown[],
    next: Run<Input, Value>,
    mode: Mode,
    wait: number,
  ) {
    this.keys = keys;
    this._next = next;
    this._pacer = pacers[mode]((call: Call<Input>) => this._send(call), wait);
  }

  get idle() {
    return !this._pacer.pending;
  }

  push(call: Call<Input>): Promise<Value> {
    const { promise } = this._result;
    this._held = true;
    this._pacer(call);
    return promise;
  }

  flush() {
    this._pacer.flush();
  }

  drop(reason: unknown) {
    this._pacer.cancel();
    if (!this._held) return;
    const { reject } = this._result;
    this._result = Promise.withResolvers<Value>();
    this._held = false;
    reject(reason);
  }

  private _send(call: Call<Input>) {
    const { resolve, reject } = this._result;
    this._result = Promise.withResolvers<Value>();
    this._held = false;
    this._next(call).then(resolve, reject);
  }
}

function same(left: readonly unknown[], right: readonly unknown[]) {
  return (
    left.length === right.length &&
    left.every((key, index) => key === right[index])
  );
}

class Slots<Input, Value> {
  private readonly _slots = new Set<Slot<Input, Value>>();
  private readonly _mode: Mode;
  private readonly _wait: number;
  private _closed?: AbortSignal;

  constructor(mode: Mode, wait: number) {
    this._mode = mode;
    this._wait = wait;
  }

  push(next: Run<Input, Value>, call: Call<Input>): Promise<Value> {
    this._watch(call.closed);
    for (const slot of this._slots) if (slot.idle) this._slots.delete(slot);
    let slot = [...this._slots].find((slot) => same(slot.keys, call.keys));
    if (!slot) {
      slot = new Slot(call.keys, next, this._mode, this._wait);
      this._slots.add(slot);
    }
    return slot.push(call);
  }

  drop = (reason: unknown) => {
    for (const slot of this._slots) slot.drop(reason);
    this._slots.clear();
  };

  private _watch(closed: AbortSignal) {
    if (this._closed) return;
    this._closed = closed;
    closed.addEventListener('abort', this._flush, { once: true });
  }

  private _flush = () => {
    for (const slot of this._slots) slot.flush();
    this._slots.clear();
  };
}

function pace<Input, Value, Kind extends Mode>(
  wait: number,
  mode: Kind,
): Paced<Input, Value, Kind> {
  const slots = new Slots<Input, Value>(mode, wait);
  return {
    stage: 'pace',
    group: 'pace',
    mode,
    drop: slots.drop,
    wrap: (next) => (call) => slots.push(next, call),
  };
}

export function debounce<Input, Value>(
  wait: number,
): Paced<Input, Value, 'debounce'> {
  return pace(wait, 'debounce');
}

export function throttle<Input, Value>(
  wait: number,
): Paced<Input, Value, 'throttle'> {
  return pace(wait, 'throttle');
}
