import { ApiClient } from '@slink/api';
import type { z } from 'zod';

import type { CommentItem, CommentListingResponse } from '@slink/api/Response';
import { change } from '@slink/api/Response/Comment/CommentResponse';

import { CommentEventType } from '@slink/lib/enum/CommentEventType';
import { SortOrder } from '@slink/lib/enum/SortOrder';
import { subscribe } from '@slink/lib/services/mercure.service';
import { AbstractHttpState } from '@slink/lib/state/core/AbstractHttpState.svelte';
import { IndexedList } from '@slink/lib/state/core/IndexedList.svelte';

export class CommentListState extends AbstractHttpState<CommentListingResponse> {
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
    super();
  }

  async load(): Promise<void> {
    await this.fetch(
      () => ApiClient.comment.getComments(this.imageId),
      (response) => {
        this._list.set(response.data);
        this._total = response.meta.total;
        this._loadedPages = 1;
        this._hasLoaded = true;
      },
    );
  }

  async loadMore(): Promise<void> {
    if (this.isLoading || !this.hasMore) return;

    await this.fetch(
      () => ApiClient.comment.getComments(this.imageId, this._loadedPages + 1),
      (response) => {
        response.data.forEach((comment) => this._list.insert(comment));
        this._total = response.meta.total;
        this._loadedPages += 1;
      },
    );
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
    const replyingTo = this._replyingTo;

    const comment = await ApiClient.comment.createComment(
      this.imageId,
      content,
      replyingTo?.id,
    );

    this._list.insert(comment);
    this.clearInputState();
  }

  async updateComment(commentId: string, content: string): Promise<void> {
    await ApiClient.comment.updateComment(commentId, content);
    this._list.patch(commentId, {
      content,
      displayContent: content,
      isEdited: true,
    });
    this._editingComment = null;
  }

  async deleteComment(commentId: string): Promise<void> {
    await ApiClient.comment.deleteComment(commentId);
    this._list.patch(commentId, { isDeleted: true });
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
