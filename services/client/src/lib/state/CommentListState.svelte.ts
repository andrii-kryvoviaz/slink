import { ApiClient } from '@slink/api';
import { onDestroy } from 'svelte';
import type { z } from 'zod';

import type { CommentItem } from '@slink/api/Response';
import { change } from '@slink/api/Response/Comment/CommentResponse';

import { CommentEventType } from '@slink/lib/enum/CommentEventType';
import { SortOrder } from '@slink/lib/enum/SortOrder';
import { subscribe } from '@slink/lib/services/mercure.service';
import { IndexedList } from '@slink/lib/state/core/IndexedList.svelte';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { resource } from '@slink/lib/state/core/resource.svelte';

export class CommentListState {
  private readonly creation = mutation(
    (_signal: AbortSignal, content: string, parent?: string) =>
      ApiClient.comment.createComment(this.imageId, content, parent),
    {
      success: (comment) => {
        this._list.insert(comment);
      },
    },
  );
  private readonly update = mutation(
    (_signal: AbortSignal, id: string, content: string) =>
      ApiClient.comment.updateComment(id, content),
    {
      key: (id) => id,
      success: (_value, id, content) => {
        this._list.patch(id, {
          content,
          displayContent: content,
          isEdited: true,
        });
      },
    },
  );
  private readonly deletion = mutation(
    (_signal: AbortSignal, id: string) => ApiClient.comment.deleteComment(id),
    {
      key: (id) => id,
      success: (_value, id) => {
        this._list.patch(id, { isDeleted: true });
      },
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
  private _replyingTo: CommentItem | null = $state(null);
  private _editingComment: CommentItem | null = $state(null);
  private _hasLoaded = $state(false);
  private _total = $state(0);
  private _loadedPages = 0;

  constructor(
    private readonly imageId: string,
    private readonly order: () => SortOrder,
  ) {
    onDestroy(() => this.listing.stop());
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

  get comments(): CommentItem[] {
    return this.order() === SortOrder.Asc
      ? this._list.items
      : [...this._list.items].reverse();
  }

  get replyingTo(): CommentItem | null {
    return this._replyingTo;
  }

  get editingComment(): CommentItem | null {
    return this._editingComment;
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

  async createComment(content: string): Promise<void> {
    await this.creation(content, this._replyingTo?.id);
    this.clearInputState();
  }

  async updateComment(id: string, content: string): Promise<void> {
    await this.update(id, content);
    this._editingComment = null;
  }

  async deleteComment(id: string): Promise<void> {
    await this.deletion(id);
  }

  startReply(comment: CommentItem): void {
    this._replyingTo = comment;
    this._editingComment = null;
  }

  startEdit(comment: CommentItem): void {
    this._editingComment = comment;
    this._replyingTo = null;
  }

  cancelReply(): void {
    this._replyingTo = null;
  }

  cancelEdit(): void {
    this._editingComment = null;
  }

  private clearInputState(): void {
    this._replyingTo = null;
    this._editingComment = null;
  }

  listen() {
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
