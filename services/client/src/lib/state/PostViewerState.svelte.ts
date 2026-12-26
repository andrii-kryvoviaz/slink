import { ApiClient } from '@slink/api';

import { SvelteSet } from 'svelte/reactivity';

import type { ResourceItem } from '@slink/api/Response';

import { unavailable } from '@slink/lib/state/core/access';
import type { Feed } from '@slink/lib/state/core/feed/Feed.svelte';
import { close } from '@slink/lib/state/scope';
import type { Link } from '@slink/lib/state/viewer/Link';

import type { Direction } from '@slink/utils/ui/keyboard';

export type MediaItem = ResourceItem;

export interface MediaFeed {
  readonly media: MediaItem[];
  readonly feed: Pick<
    Feed<object, unknown>,
    'ready' | 'more' | 'next' | 'retry' | 'status' | 'pages'
  >;
  readonly link: Link;
}

type Source = Pick<MediaFeed, 'media'> & Partial<Pick<MediaFeed, 'feed'>>;

function appendable(feed: MediaFeed['feed'] | undefined) {
  return Boolean(feed?.ready && feed.more);
}

const stages = {
  image: true,
  video: false,
  collection: false,
} as const satisfies Record<MediaItem['type'], boolean>;

function staged({ media }: Source) {
  return media.filter(({ type }) => stages[type]);
}

const limits = { render: 1, preload: 2, remaining: 3 } as const;

export class Viewer {
  private selection = $state.raw<{ source: Source; id: string }>();
  private opened = $state(false);
  private request = $state.raw<{ id: string; phase: 'loading' | 'failed' }>();
  readonly failed = $derived(this.request?.phase === 'failed');

  private readonly rows = $derived.by(() => {
    if (!this.selection) return [];
    return staged(this.selection.source);
  });
  private readonly index = $derived(
    this.rows.findIndex((item) => item.id === this.selection?.id),
  );
  readonly current = $derived(this.rows[this.index] ?? null);
  readonly items = $derived(this.range(limits.render));
  readonly collapsed = new SvelteSet<string>();
  readonly selected = $derived(Boolean(this.selection));
  readonly navigation = $derived(Boolean(this.selection?.source.feed));
  readonly hasPrev = $derived(this.index > 0);
  readonly hasNext = $derived(
    this.index >= 0 &&
      (this.index < this.rows.length - 1 ||
        appendable(this.selection?.source.feed)),
  );

  readonly retry = $derived.by(() => {
    const feed = this.selection?.source.feed;
    if (this.hasNext || !feed || feed.status.error === undefined) return;
    if (this.rows.length) return feed.retry;
  });

  readonly adjacent = $derived(
    this.opened
      ? this.range(limits.preload).filter(
          (item) => item.id !== this.selection?.id,
        )
      : [],
  );

  constructor(private readonly input: MediaFeed) {
    close(this.destroy);
  }

  get isOpen() {
    return this.opened;
  }

  private range(radius: number) {
    if (this.index < 0) return [];
    return this.rows.slice(
      Math.max(0, this.index - radius),
      this.index + radius + 1,
    );
  }

  open(id: string) {
    return this.select(
      this.input,
      staged(this.input).findIndex((item) => item.id === id),
    );
  }

  move(direction: Direction) {
    if (!this.opened || !this.selection || this.index < 0) return false;
    const step = direction === 'next' ? 1 : -1;
    if (direction === 'next' && this.index === this.rows.length - 1) {
      void this.advance(this.selection);
      return false;
    }
    return this.select(this.selection.source, this.index + step);
  }

  private async advance(selection: NonNullable<typeof this.selection>) {
    const { feed } = selection.source;
    const visited = new Set<string>();
    while (feed && appendable(feed)) {
      const cursor = feed.pages.nextCursor;
      if (!cursor || visited.has(cursor)) return;
      visited.add(cursor);
      await feed.next();
      if (!this.opened || this.selection !== selection || this.index < 0)
        return;
      if (this.select(selection.source, this.index + 1)) return;
    }
  }

  private select(source: Source, index: number) {
    const rows = staged(source);
    const item = rows[index];
    if (!item) return false;

    this.request = undefined;
    this.selection = { source, id: item.id };
    this.opened = true;
    void this.input.link.write(item.id);

    const remaining = rows.length - index - 1;
    if (remaining <= limits.remaining && appendable(source.feed)) {
      void source.feed?.next();
    }
    return true;
  }

  dismiss = () => {
    this.request = undefined;
    this.opened = false;
    return this.input.link.write();
  };

  clear() {
    this.selection = undefined;
    this.collapsed.clear();
  }

  destroy = () => {
    this.input.link.cancel();
    this.request = undefined;
    this.opened = false;
    this.clear();
  };

  retryLink = () => {
    this.request = undefined;
    return this.restore(this.input.link.post);
  };

  async restore(id: string | null, ready = true) {
    if (this.request?.id === id) return;
    this.request = undefined;
    if (!id || !ready || this.input.link.post !== id) return;
    if (this.open(id)) return;

    const request = { id, phase: 'loading' } as const;
    this.request = request;
    const current = () =>
      this.request === request && this.input.link.post === id;
    try {
      const media = await ApiClient.image.getMedia(id);
      if (!current() || this.select({ media: [media] }, 0)) return;
      return this.input.link.write();
    } catch (cause) {
      if (!current()) return;
      if (unavailable(cause)) return this.input.link.write();
      this.request = { id, phase: 'failed' };
    } finally {
      if (this.request === request) this.request = undefined;
    }
  }
}
