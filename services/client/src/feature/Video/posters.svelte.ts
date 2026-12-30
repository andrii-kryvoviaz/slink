import { z } from 'zod';

import { browser } from '$app/env';
import { on } from 'svelte/events';

import { poster } from '@slink/api/Response/Common/Fields';

import {
  connected,
  subscribe,
  topics,
} from '@slink/lib/services/mercure.service';
import { close, use } from '@slink/lib/state';
import { Images } from '@slink/lib/state/entity';
import { Query } from '@slink/lib/state/entity/query';

import { type Poster, stages } from './clip';

const limits = { topics: 100 } as const;
const message = z.object({ id: z.string(), poster });

export class Posters {
  private readonly images = use(Images).store;
  private readonly waiting = new Set<{ id: string }>();
  private readonly expected = new Set<string>();
  private covered: string[] = [];
  private disconnect: (() => void) | undefined;

  constructor() {
    if (!browser) return;
    close(on(document, 'visibilitychange', this.connect));
    close(() => {
      this.waiting.clear();
      this.connect();
    });
  }

  wait(poster: () => Poster) {
    const { id, src, state } = $derived(poster());
    const stage = $derived.by(() => {
      if (!src) return stages.none;
      if (!stages[state].waits) return stages[state];
      const known = this.images.edit(id);
      if (known?.type !== 'video') return stages[state];
      return stages[known.media?.poster ?? state];
    });

    new Query(this.images, () => id);

    $effect(() => {
      if (stage.waits) {
        return this.join(id);
      }
    });

    return {
      get pending() {
        return stage.waits;
      },
      get src() {
        if (stage.shown) {
          return src;
        }
      },
    };
  }

  private join(id: string): () => void {
    const entry = { id };
    this.waiting.add(entry);
    queueMicrotask(this.connect);

    return () => {
      this.waiting.delete(entry);
      queueMicrotask(this.connect);
    };
  }

  private readonly connect = (): void => {
    const missing = new Set<string>();
    if (!document.hidden) {
      for (const { id } of this.waiting) missing.add(`${topics.posters}${id}`);
    }

    const wanted = [...missing].slice(0, limits.topics);
    if (
      wanted.length &&
      connected(this.covered) &&
      wanted.every((topic) => this.expected.has(topic))
    ) {
      return;
    }

    this.disconnect?.();
    this.disconnect = undefined;
    this.covered = wanted;
    this.expected.clear();
    if (!wanted.length) {
      return;
    }

    for (const topic of wanted) this.expected.add(topic);
    this.disconnect = subscribe(wanted, message, ({ id, poster }) => {
      this.expected.delete(`${topics.posters}${id}`);
      this.images.patch(id, { type: 'video', media: { poster } });
    });
  };
}
