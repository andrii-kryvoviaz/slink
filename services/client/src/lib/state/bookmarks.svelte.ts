import { ApiClient } from '@slink/api';

import type { BookmarkStatusResponse } from '@slink/api/Response/Bookmark/BookmarkResponse';

import { account } from '@slink/lib/auth/account.svelte';
import { close, use } from '@slink/lib/state';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

import { mutation } from './core/mutation.svelte';
import { failure, ignore, key, report, success } from './core/operation';
import { Images } from './entity';

type Status = BookmarkStatusResponse;

type Command = {
  id: string;
  value: boolean;
  base?: Partial<Status>;
};

export class Bookmarks {
  private readonly listeners = new Set<() => Promise<unknown>>();

  private readonly images = use(Images).store;
  private readonly send = mutation(async (command: Command) => {
    const { id, value, base } = command;
    const status = this.view(id, base);
    const changes: Partial<Status> = { isBookmarked: value };
    if (status.bookmarkCount !== undefined) {
      changes.bookmarkCount = Math.max(
        0,
        status.bookmarkCount + Number(value) - Number(status.isBookmarked),
      );
    }
    const change = this.images.begin(id, changes);
    if (!change) return;
    try {
      let response: Status | undefined;
      if (value) response = await ApiClient.bookmark.addBookmark(id);
      else response = await ApiClient.bookmark.removeBookmark(id);
      return { change, value: response ?? changes };
    } catch (error) {
      change.revert();
      throw error;
    }
  }).pipe(
    key((command) => command.id),
    ignore(),
    success(async (receipt, { value }) => {
      if (!receipt) return;
      receipt.change.commit(receipt.value);
      if (value) toast.success(messages.bookmark.added);
      await Promise.all(
        [...this.listeners].map(async (refresh) => {
          try {
            await refresh();
          } catch (error) {
            report(error);
          }
        }),
      );
    }),
    failure(() => toast.error(messages.bookmark.failedToUpdate)),
  );

  constructor() {
    close(() => this.listeners.clear());
  }

  view(id: string, base: Partial<Status> = {}) {
    const facts = this.images.edit(id);
    return {
      isBookmarked:
        account.signed && (facts?.isBookmarked ?? base.isBookmarked ?? false),
      bookmarkCount: facts?.bookmarkCount ?? base.bookmarkCount,
      pending: this.send.has(id) || this.images.pending(id),
    };
  }

  watch(refresh: () => Promise<unknown>) {
    this.listeners.add(refresh);
    return () => {
      this.listeners.delete(refresh);
    };
  }

  set = (command: Command) => this.send(command).catch(() => {});

  remove = (id: string) => this.set({ id, value: false });
}
