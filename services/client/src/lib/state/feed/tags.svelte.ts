import { ApiClient } from '@slink/api';

import type { Tag, TagOrderBy } from '@slink/api/Resources/TagResource';

import type { ViewMode } from '@slink/lib/settings';
import type { Feed, Initial } from '@slink/lib/state/core/feed/Feed.svelte';
import { type Store, tags } from '@slink/lib/state/entity';
import * as listings from '@slink/lib/state/feed/listings';
import { Tree } from '@slink/lib/state/tag/Tree.svelte';
import { extractErrorMessage } from '@slink/lib/utils/error/extractErrorMessage';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { Search } from '@slink/utils/navigation/search.svelte';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

export type Input = Initial<Tag, { term: string; mode: ViewMode }>;

type Sorting = { orderBy: TagOrderBy; order: 'asc' | 'desc' };

export type Filter = { search: string; mode: ViewMode } & Partial<Sorting>;

export class Tags {
  private mode = $state<ViewMode>('list');
  private readonly input: Search;
  private sorting = $state.raw<Sorting>();
  private readonly store: Store<Tag>;

  readonly feed: Feed<Tag, Filter>;
  readonly tree = new Tree((error) =>
    this._notify(error, 'Failed to load child tags. Please try again.'),
  );

  constructor(data: Input) {
    this.mode = data.mode;
    this.store = tags();
    this.input = new Search(data.term, this.tree.clear);
    this.feed = listings.tags.open(data, {
      filter: () => ({
        search: this.input.settled,
        mode: this.mode,
        ...this.sorting,
      }),
    }).feed;
  }

  setViewMode(viewMode: ViewMode) {
    if (this.mode === viewMode) return;
    this.mode = viewMode;
    this.feed.clear();
    this.tree.clear();
  }

  get search() {
    return this.input.current;
  }

  set search(value: string) {
    this.input.current = value;
  }

  get searching(): boolean {
    return this.search.trim().length > 0;
  }

  setSorting(orderBy: TagOrderBy | null, order: 'asc' | 'desc') {
    this.sorting = orderBy ? { orderBy, order } : undefined;
  }

  async moveTag(id: string, newParentId: string | null): Promise<void> {
    try {
      const tag = this._findTag(id);
      const tagName = tag?.name || 'tag';

      await ApiClient.tag.moveTag({ id, newParentId });
      toast.success(messages.tag.moved(tagName));
      await this.refetch();
    } catch (error) {
      this._notify(error, 'Failed to move tag. Please try again.');
      throw error;
    }
  }

  async deleteTag(id: string): Promise<void> {
    try {
      const tag = this._findTag(id);
      const tagName = tag?.name || 'tag';

      await ApiClient.tag.deleteTag(id);
      toast.success(messages.tag.deleted(tagName));
      const listed = this.feed.has(id);
      this.tree.clear();
      this.store.remove([id]);
      if (!listed) await this.refetch();
    } catch (error) {
      this._notify(error, 'Failed to delete tag. Please try again.');
      throw error;
    }
  }

  async refetch(): Promise<void> {
    this.tree.clear();
    if (this.mode === 'tree' && this.searching) return this.feed.restart();
    await this.feed.refresh();
  }

  private _notify(error: unknown, fallback: string): void {
    if (error instanceof Error) {
      toast.error(extractErrorMessage(error, fallback));
      return;
    }

    toast.error(fallback);
  }

  private _findTag(id: string): Tag | undefined {
    return this.feed.get(id) ?? this.tree.find(id);
  }
}
