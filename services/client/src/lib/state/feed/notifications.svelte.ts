import { ApiClient } from '@slink/api';
import { onDestroy, untrack } from 'svelte';

import { calendarDayKey } from '#lib/utils/date.svelte.js';

import type { NotificationItem } from '@slink/api/Response';

import {
  Feed,
  type Initial,
  type Seed,
} from '@slink/lib/state/core/feed/Feed.svelte';
import { limits } from '@slink/lib/state/core/feed/paging';
import * as listings from '@slink/lib/state/feed/listings';
import { Unread } from '@slink/lib/state/notification/Unread.svelte';

import { Late } from '@slink/utils/async/late';
import {
  type NotificationFilterId,
  NotificationGrouping,
} from '@slink/utils/notification';

export type Input = Initial<NotificationItem>;

export class Notifications {
  activeFilter = $state<NotificationFilterId>('all');
  readonly isFiltered = $derived(this.activeFilter !== 'all');
  readonly unread = new Unread();
  readonly feed: Feed<NotificationItem, NotificationFilterId>;

  constructor(initial: () => Input) {
    const { listing } = initial();
    const { key, paging, load, after } = listings.inbox;
    this.feed = new Feed<NotificationItem, NotificationFilterId>(
      {
        key,
        paging,
        after,
        load: (query, filter, signal) => {
          const read = () => {
            if (filter === 'unread' && query.page > 1)
              return this.window(query.page, query.limit, signal);
            return load(query, filter, ApiClient);
          };
          return this.unread.read(read, signal, filter === 'unread');
        },
      },
      listing,
      {
        size: () => limits.notifications,
        filter: () => this.activeFilter,
      },
    );
    onDestroy(this.unread.cancel);
    $effect(() => {
      const listing = initial().listing;
      untrack(() => void this.prime(listing));
    });
  }

  private async prime(seed: Seed<NotificationItem>) {
    let listing = seed;
    if (listing instanceof Late) listing = await listing.promise;
    if (listing?.data.length && !this.isFiltered) void this.unread.refresh();
  }

  private async window(page: number, limit: number, signal: AbortSignal) {
    const rows = this.feed.items;
    const offset = rows.filter((item) => !item.isRead).length;
    const first = Math.floor(offset / limit) + 1;
    const skip = offset % limit;
    const read = (index: number) =>
      listings.inbox.load({ page: index, limit }, 'unread', ApiClient);
    const { data, meta } = await read(first);
    const items = data.slice(skip);
    if (skip && first * limit < meta.total && !signal.aborted) {
      const next = await read(first + 1);
      items.push(...next.data.slice(0, skip));
    }
    return {
      data: items,
      meta: { ...meta, page, total: meta.total + rows.length - offset },
    };
  }

  public applyFilter(id: NotificationFilterId): void {
    if (id === this.activeFilter) return;

    this.activeFilter = id;
    this.feed.clear();
  }

  readonly timeline = $derived.by(() => {
    let previous: string | undefined;
    return NotificationGrouping.group(this.feed.items).map((group) => {
      const date = new Date(group.latestTimestamp * 1000);
      const key = calendarDayKey(date);
      const day = previous === key ? undefined : date;
      previous = key;
      return { group, day };
    });
  });

  async mark(items: readonly NotificationItem[]) {
    const ids = items.filter((item) => !item.isRead).map((item) => item.id);

    if (ids.length === 0) return;

    const write = Promise.allSettled(
      ids.map((id) => ApiClient.notification.markAsRead(id)),
    );
    return this.unread.write(write, (results) => {
      let fulfilled = 0;
      results.forEach((result, index) => {
        if (result.status !== 'fulfilled') return;

        const item = this.feed.get(ids[index]);
        if (!item || item.isRead) return;

        this.feed.update(ids[index], { isRead: true });
        fulfilled += 1;
      });
      return fulfilled;
    });
  }

  public async markAllAsRead(): Promise<void> {
    await this.unread
      .write(ApiClient.notification.markAllAsRead(), () => {
        for (const item of this.feed.items) {
          this.feed.update(item.id, { isRead: true });
        }
        return 'all';
      })
      .catch(() => undefined);
  }
}
