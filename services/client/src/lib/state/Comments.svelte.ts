import { ApiClient } from '@slink/api';
import type { z } from 'zod';

import type { CommentItem } from '@slink/api/Response';
import { change } from '@slink/api/Response/Comment/CommentResponse';

import { CommentEventType } from '@slink/lib/enum/CommentEventType';
import { SortOrder, toggleSortOrder } from '@slink/lib/enum/SortOrder';
import { subscribe } from '@slink/lib/services/mercure.service';
import { context, use } from '@slink/lib/state';
import { IndexedList } from '@slink/lib/state/core/IndexedList.svelte';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { resource } from '@slink/lib/state/core/resource.svelte';

import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

export const Input = context<{
  readonly image: string;
  order: SortOrder;
}>();

type Draft = { kind: 'reply' | 'edit'; comment: CommentItem };

const report = (cause: unknown) => {
  if (cause instanceof Error) printErrorsAsToastMessage(cause);
};

export class Comments {
  private readonly input = use(Input);
  private readonly imageId = this.input.image;
  private readonly creation = mutation(
    ({ content, parent }: { content: string; parent?: string }) =>
      ApiClient.comment.createComment(this.imageId, content, parent),
    {
      success: (comment) => {
        this._list.insert(comment);
      },
      error: report,
    },
  );
  private readonly update = mutation(
    ({ id, content }: { id: string; content: string }) =>
      ApiClient.comment.updateComment(id, content),
    {
      key: ({ id }) => id,
      success: (_value, { id, content }) => {
        this._list.patch(id, {
          content,
          displayContent: content,
          isEdited: true,
        });
      },
      error: report,
    },
  );
  private readonly deletion = mutation(
    ({ id }: { id: string }) => ApiClient.comment.deleteComment(id),
    {
      key: ({ id }) => id,
      success: (_value, { id }) => {
        this._list.patch(id, { isDeleted: true });
      },
      error: report,
    },
  );
  private page = 1;
  private readonly listing = resource(
    () => this.page,
    (_signal: AbortSignal, page) =>
      ApiClient.comment.getComments(this.imageId, page),
  );
  get isLoading() {
    return this.listing.pending;
  }
  get error() {
    return this.listing.error;
  }
  get hasError() {
    return this.listing.failed;
  }
  private _list = new IndexedList<CommentItem>({
    sortKey: (c) => c.createdAt.timestamp,
  });
  private draft = $state.raw<Draft | null>(null);
  private _hasLoaded = $state(false);
  private _total = $state(0);
  private _loadedPages = 0;

  constructor() {
    $effect(() => {
      void this.load();
    });
    $effect(() => {
      if (!this._hasLoaded) return;
      return this.listen();
    });
  }

  async load(): Promise<void> {
    this.page = 1;
    const outcome = await this.listing.run();
    if (outcome.kind !== 'success') return;
    this._list.set(outcome.value.data);
    this._total = outcome.value.meta.total;
    this._loadedPages = 1;
    this._hasLoaded = true;
  }

  async loadMore(): Promise<void> {
    if (this.isLoading || !this.hasMore) return;
    this.page = this._loadedPages + 1;
    const outcome = await this.listing.run();
    if (outcome.kind !== 'success') return;
    outcome.value.data.forEach((comment) => this._list.insert(comment));
    this._total = outcome.value.meta.total;
    this._loadedPages += 1;
  }

  get order() {
    return this.input.order;
  }
  readonly sort = () => {
    this.input.order = toggleSortOrder(this.input.order);
  };

  get comments(): CommentItem[] {
    return this.input.order === SortOrder.Asc
      ? this._list.items
      : [...this._list.items].reverse();
  }

  get replyingTo(): CommentItem | null {
    return this.draft?.kind === 'reply' ? this.draft.comment : null;
  }

  get editingComment(): CommentItem | null {
    return this.draft?.kind === 'edit' ? this.draft.comment : null;
  }

  get hasLoaded(): boolean {
    return this._hasLoaded;
  }

  get isEmpty(): boolean {
    return this._list.isEmpty;
  }

  get count(): number {
    return Math.max(this._total, this._list.size);
  }

  get hasMore(): boolean {
    return this._list.size < this._total;
  }

  get remaining(): number {
    return Math.max(this._total - this._list.size, 0);
  }

  get isLoadingMore(): boolean {
    return this.hasLoaded && this.isLoading;
  }

  get saving() {
    return this.creation.pending || this.update.pending;
  }
  get failure() {
    return this.creation.error ?? this.update.error ?? this.deletion.error;
  }
  async submit(content: string): Promise<boolean> {
    const value = content.trim();
    if (!value || this.saving) return false;
    const draft = this.draft;
    try {
      if (draft?.kind === 'edit') {
        await this.update({ id: draft.comment.id, content: value });
      } else {
        await this.creation({ content: value, parent: draft?.comment.id });
      }
      if (draft !== this.draft) return false;
      this.clear();
      return true;
    } catch {
      return false;
    }
  }
  deleting(id: string) {
    return this.deletion.has(id);
  }
  async deleteComment(id: string): Promise<void> {
    if (this.deleting(id)) return;
    try {
      await this.deletion({ id });
    } catch {}
  }
  cancel(): void {
    this.clear();
  }

  startReply(comment: CommentItem): void {
    this.draft = { kind: 'reply', comment };
  }

  startEdit(comment: CommentItem): void {
    this.draft = { kind: 'edit', comment };
  }

  private clear(): void {
    this.draft = null;
  }

  private listen() {
    return subscribe(`comments/image/${this.imageId}`, change, (data) =>
      this.receive(data),
    );
  }

  private receive(event: z.output<typeof change>): void {
    switch (event.event) {
      case CommentEventType.Created:
        this._list.insert(event.comment);
        break;
      case CommentEventType.Edited:
        this._list.update(event.comment.id, () => event.comment);
        break;
      case CommentEventType.Deleted:
        this._list.patch(event.commentId, { isDeleted: true });
        break;
    }
  }
}
