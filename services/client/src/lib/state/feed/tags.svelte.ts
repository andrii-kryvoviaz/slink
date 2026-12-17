import type { Tag, TagOrderBy } from '@slink/api/Resources/TagResource';

import type { ViewMode } from '@slink/lib/settings';
import { use } from '@slink/lib/state';
import type { Feed, Initial } from '@slink/lib/state/core/feed/Feed.svelte';
import { Tags as Catalog } from '@slink/lib/state/entity';
import * as listings from '@slink/lib/state/feed/listings';
import { Tree } from '@slink/lib/state/tag/Tree.svelte';
import { extractErrorMessage } from '@slink/lib/utils/error/extractErrorMessage';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { Search } from '@slink/utils/navigation/search.svelte';
import { withMinDuration } from '@slink/utils/time/withMinDuration';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

const timing = { minimum: 300 } as const;

export type Input = Initial<Tag, { term: string; mode: ViewMode }>;

type Sorting = { orderBy: TagOrderBy; order: 'asc' | 'desc' };

export type Filter = { search: string; mode: ViewMode } & Partial<Sorting>;

export class TagManager {
  private mode = $state<ViewMode>('list');
  private readonly input: Search;
  private sorting = $state.raw<Sorting>();
  private readonly store: Catalog;

  readonly feed: Feed<Tag, Filter>;
  readonly tree = new Tree((error) =>
    this._notify(error, 'Failed to load child tags. Please try again.'),
  );

  constructor(data: Input) {
    this.mode = data.mode;
    this.store = use(Catalog);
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
    const name = this._findTag(id)?.name || 'tag';
    try {
      await this.store.move(id, newParentId);
      toast.success(messages.tag.moved(name));
      await this.refetch();
    } catch (error) {
      if (this.store.active)
        this._notify(error, 'Failed to move tag. Please try again.');
      throw error;
    }
  }

  async deleteTag(id: string): Promise<void> {
    const name = this._findTag(id)?.name || 'tag';
    const listed = this.feed.has(id);
    try {
      await withMinDuration(this.store.erase(id), timing.minimum);
      toast.success(messages.tag.deleted(name));
      this.tree.clear();
      if (!listed) await this.refetch();
    } catch (error) {
      if (this.store.active)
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
