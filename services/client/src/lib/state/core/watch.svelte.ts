import { untrack } from 'svelte';

type Getter<Value> = () => Value;
type Sources<Values extends unknown[]> = {
  [Index in keyof Values]: Getter<Values[Index]>;
};
type Previous<Values extends unknown[]> = {
  [Index in keyof Values]: Values[Index] | undefined;
};
type Cleanup = void | (() => void);
type Callback = (value: unknown, previous: unknown) => Cleanup;
type Flush = 'post' | 'pre';

export type Options = { readonly lazy?: boolean };

type Watch = {
  <Values extends unknown[]>(
    sources: Sources<Values>,
    callback: (values: Values, previous: Previous<Values>) => Cleanup,
    options?: Options,
  ): void;
  <Value>(
    source: Getter<Value>,
    callback: (value: Value, previous: Value | undefined) => Cleanup,
    options?: Options,
  ): void;
};

function observe(
  flush: Flush,
  source: Getter<unknown> | readonly Getter<unknown>[],
  callback: Callback,
  { lazy = false }: Options = {},
) {
  let active = !lazy;
  let previous: unknown;
  let read: Getter<unknown>;
  if (typeof source === 'function') {
    read = source;
  } else {
    previous = [];
    read = () => source.map((getter) => getter());
  }
  const effect = () => {
    const value = read();
    if (!active) {
      active = true;
      previous = value;
      return;
    }
    const cleanup = untrack(() => callback(value, previous));
    previous = value;
    return cleanup;
  };
  if (flush === 'pre') {
    $effect.pre(effect);
  } else {
    $effect(effect);
  }
}

function create(flush: Flush): Watch {
  return (
    source: Getter<unknown> | readonly Getter<unknown>[],
    callback: (value: never, previous: never) => Cleanup,
    options?: Options,
  ) => observe(flush, source, callback as Callback, options);
}

export const watch = Object.assign(create('post'), { pre: create('pre') });
