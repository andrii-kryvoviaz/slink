import type { ZodType } from 'zod';

import { SvelteMap } from 'svelte/reactivity';

import { subscribe } from '@slink/lib/services/mercure.service';
import { watch } from '@slink/lib/state/core/watch.svelte';
import type { Store } from '@slink/lib/state/entity/store.svelte';

import type { DeepPartial } from '@slink/utils/object/deepMerge';
import { same } from '@slink/utils/object/same';
import { throttle } from '@slink/utils/time/pace';

import type { Feed } from './Feed.svelte';

const timing = {
  refresh: 100,
  retry: 1000,
  jitter: 500,
  maximum: 30_000,
} as const;

export type Change<A, E> = {
  id: string;
  remove?: true;
  value?: DeepPartial<E>;
  item?: A;
};

export type Catchup<T extends object, F, A> = (
  feed: Feed<T, F>,
  arrivals: SvelteMap<string, A>,
  context: { sync: boolean; signal: AbortSignal },
) => Promise<void>;

export function live<T extends object, F, E extends object, A extends object>(
  topic: string,
  schema: ZodType<Change<A, E>>,
  catchup?: Catchup<T, F, A>,
) {
  return (feed: Feed<T, F>, store: Store<E>) => {
    const arrivals = new SvelteMap<string, A>();
    let sync = false;
    let connected = false;
    let stopped = false;
    let retry = 0;
    let again = false;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | undefined;

    const later = (delay: number) => {
      clearTimeout(timer);
      timer = setTimeout(() => refresh(), delay);
    };

    const run = async () => {
      if (stopped) return;
      if (!catchup) {
        await feed.refresh();
        return;
      }
      if (controller || feed.status.loading) {
        again = true;
        return;
      }
      const current = new AbortController();
      controller = current;
      const { signal } = current;
      const job = catchup(feed, arrivals, { sync, signal });
      feed.track(job);
      try {
        await job;
        if (signal.aborted) return;
        sync = false;
        retry = 0;
      } catch {
        if (signal.aborted) return;
        retry = Math.min(retry * 2 || timing.retry, timing.maximum);
        later(retry);
      } finally {
        if (controller === current) controller = undefined;
        if (again && !feed.status.loading && !stopped) {
          again = false;
          refresh();
        }
      }
    };

    const refresh = throttle(() => void run(), timing.refresh);

    const reset = () => {
      refresh.cancel();
      controller?.abort();
      controller = undefined;
      clearTimeout(timer);
      arrivals.clear();
      sync = false;
      again = false;
      retry = 0;
    };

    const receive = ({ id, remove, value, item }: Change<A, E>) => {
      if (remove) {
        arrivals.delete(id);
        feed.remove([id]);
        return;
      }
      if (!value) return;
      if (feed.has(id)) {
        store.patch(id, value);
        return;
      }
      if (!item) return;
      arrivals.set(id, item);
      refresh();
    };

    const root = $effect.root(() => {
      watch(
        () => feed.filter,
        (next, last) => {
          if (!same(next, last)) reset();
        },
        { lazy: true },
      );
      watch(
        () => feed.status.loading,
        (loading) => {
          if (loading && controller) {
            controller.abort();
            controller = undefined;
            again = true;
            return;
          }
          if (!loading && again && !controller) {
            again = false;
            refresh();
          }
        },
        { lazy: true },
      );
    });

    const close = subscribe(topic, schema, receive, () => {
      const delay = connected ? Math.random() * timing.jitter : 0;
      connected = true;
      sync = true;
      if (delay) later(delay);
      else refresh();
    });

    return () => {
      stopped = true;
      close();
      root();
      reset();
    };
  };
}
