import { untrack } from 'svelte';

import { SvelteMap } from 'svelte/reactivity';

import {
  command as bind,
  mutation,
} from '@slink/lib/state/core/mutation.svelte';
import {
  type Span,
  duration,
  failure,
  key,
  queue,
  success,
} from '@slink/lib/state/core/operation';
import type { Store } from '@slink/lib/state/entity/store.svelte';

import type { DeepPartial } from '@slink/utils/object/deepMerge';

export type Change<Value> =
  | { kind: 'patch'; id: string; value: DeepPartial<Value> }
  | { kind: 'remove'; id: string };

export type Status = 'saving' | 'error' | 'saved' | null;

type Outcome = { kind: 'saved' } | { kind: 'error'; cause: unknown };

type Written<Value, Result> = {
  value: Result;
  changes: readonly Change<Value>[];
};

export function writer<Value extends object>(store: Store<Value>) {
  const outcomes = new SvelteMap<string, Outcome>();
  const flights = new SvelteMap<string, number>();
  const tails = new Map<unknown, Promise<unknown>>();

  const apply = (changes: readonly Change<Value>[]) => {
    for (const change of changes) {
      if (change.kind === 'patch') store.patch(change.id, change.value);
      else store.remove([change.id]);
    }
  };

  const settle = (ids: readonly string[], outcome: Outcome) => {
    for (const id of ids) outcomes.set(id, outcome);
  };

  const count = (ids: readonly string[], change: number) =>
    untrack(() => {
      for (const id of ids) {
        const total = (flights.get(id) ?? 0) + change;
        if (total === 0) flights.delete(id);
        else flights.set(id, total);
      }
    });

  async function track<Result>(
    keys: readonly string[],
    send: () => Promise<Result>,
  ): Promise<Result> {
    const ids = [...new Set(keys)];
    for (const id of ids) outcomes.delete(id);
    count(ids, 1);
    store.retain(ids);
    try {
      return await send();
    } finally {
      store.release(ids);
      count(ids, -1);
    }
  }

  const batch = mutation(
    ({
      request,
    }: {
      ids: readonly string[];
      request: () => Promise<readonly Change<Value>[]>;
      span: Span;
    }) => request(),
  ).pipe(
    key(({ ids }) => ids),
    queue(tails),
    duration(({ span }) => span),
    success((changes, { ids }) => {
      apply(changes);
      settle(ids, { kind: 'saved' });
    }),
    failure((cause, { ids }) => settle(ids, { kind: 'error', cause })),
  );

  function run<Result>(
    keys: readonly string[],
    request: () => Promise<Written<Value, Result>>,
    span: Span = {},
  ): Promise<Result> {
    return track(keys, async () => {
      const output: { result?: { value: Result } } = {};
      await batch({
        ids: [...new Set(keys)],
        request: async () => {
          const result = await request();
          output.result = result;
          return result.changes;
        },
        span,
      });
      if (!output.result) throw new Error('Missing mutation result.');
      return output.result.value;
    });
  }

  function command<Input extends { id: string }, Result>(
    request: (input: Input) => Promise<Written<Value, Result>>,
    span: Span = {},
  ) {
    const send = mutation(request).pipe(
      key(({ id }) => id),
      queue(tails),
      duration(span),
      success(({ changes }, { id }) => {
        apply(changes);
        settle([id], { kind: 'saved' });
      }),
      failure((cause, { id }) => settle([id], { kind: 'error', cause })),
    );
    return bind(
      (input: Input): Promise<Result> =>
        track([input.id], async () => (await send(input)).value),
      { has: send.has },
    );
  }

  function error(id: string) {
    const outcome = outcomes.get(id);
    if (outcome?.kind === 'error') return outcome.cause;
  }

  function pending(id: string) {
    return flights.has(id);
  }

  function status(id: string): Status {
    if (pending(id)) return 'saving';
    return outcomes.get(id)?.kind ?? null;
  }

  return {
    get active() {
      return batch.active;
    },
    pending,
    error,
    status,
    run,
    command,
  };
}
