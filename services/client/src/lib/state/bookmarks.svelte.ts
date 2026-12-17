import { ApiClient } from '@slink/api';

import { page } from '$app/state';

import type { BookmarkStatusResponse } from '@slink/api/Response/Bookmark/BookmarkResponse';

import { close, use } from '@slink/lib/state';

import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

import { mutation } from './core/mutation.svelte';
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
  private readonly send = mutation(
    async (command: Command) => {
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
    },
    {
      key: (command) => command.id,
      success: async (receipt) => {
        if (!receipt) return;
        receipt.change.commit(receipt.value);
        await Promise.all(
          [...this.listeners].map(async (refresh) => {
            try {
              await refresh();
            } catch (error) {
              this.report(error);
            }
          }),
        );
      },
    },
  );

  constructor() {
    close(() => this.listeners.clear());
  }

  private report(error: unknown) {
    printErrorsAsToastMessage(
      error instanceof Error ? error : new Error(String(error)),
    );
  }

  view(id: string, base: Partial<Status> = {}) {
    const facts = this.images.edit(id);
    return {
      isBookmarked:
        !!page.data.user && (facts?.isBookmarked ?? base.isBookmarked ?? false),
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

  async set(command: Command) {
    try {
      return Boolean(await this.send(command));
    } catch (error) {
      if (!this.send.active) return false;
      throw error;
    }
  }

  remove(id: string) {
    return this.set({ id, value: false });
  }
}
