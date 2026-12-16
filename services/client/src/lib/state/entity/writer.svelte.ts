import { SvelteMap } from 'svelte/reactivity';

import { mutation } from '@slink/lib/state/core/mutation.svelte';
import type { Store } from '@slink/lib/state/entity/store.svelte';

import type { DeepPartial } from '@slink/utils/object/deepMerge';
import { withMinDuration } from '@slink/utils/time/withMinDuration';

export type Change<Value> =
  | { kind: 'patch'; id: string; value: DeepPartial<Value> }
  | { kind: 'remove'; id: string };

export function writer<Value extends object>(store: Store<Value>) {
  const errors = new SvelteMap<string, unknown>();
  const command = mutation(
    (
      _signal: AbortSignal,
      _ids: readonly string[],
      request: () => Promise<readonly Change<Value>[]>,
      minimum: number,
    ) => withMinDuration(request(), minimum),
    {
      keys: (ids) => ids,
      success: (changes, ids) => {
        for (const change of changes) {
          if (change.kind === 'patch') store.patch(change.id, change.value);
          else store.remove([change.id]);
        }
        for (const id of ids) errors.delete(id);
      },
      error: (error, ids) => {
        for (const id of ids) errors.set(id, error);
      },
    },
  );

  async function run<Result>(
    keys: readonly string[],
    request: () => Promise<{
      value: Result;
      changes: readonly Change<Value>[];
    }>,
    minimum = 0,
  ): Promise<Result> {
    const ids = [...new Set(keys)];
    for (const id of ids) errors.delete(id);
    store.retain(ids);
    const output: { result?: { value: Result } } = {};
    try {
      await command(
        ids,
        async () => {
          const result = await request();
          output.result = result;
          return result.changes;
        },
        minimum,
      );
      if (!output.result) throw new Error('Missing mutation result.');
      return output.result.value;
    } finally {
      store.release(ids);
    }
  }

  return {
    get active() {
      return command.active;
    },
    pending: (id: string) => command.has(id),
    error: (id: string) => errors.get(id),
    run,
  };
}
