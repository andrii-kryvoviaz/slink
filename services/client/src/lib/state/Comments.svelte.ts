import { ApiClient } from '@slink/api';
import type { z } from 'zod';

import type { CommentItem } from '@slink/api/Response';
import { change } from '@slink/api/Response/Comment/CommentResponse';

import { account } from '@slink/lib/auth/account.svelte';
import { CommentEventType } from '@slink/lib/enum/CommentEventType';
import { SortOrder, toggleSortOrder } from '@slink/lib/enum/SortOrder';
import { subscribe } from '@slink/lib/services/mercure.service';
import { IndexedList } from '@slink/lib/state/core/IndexedList.svelte';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import {
  failure,
  ignore,
  key,
  report,
  success,
} from '@slink/lib/state/core/operation';
import { resource } from '@slink/lib/state/core/resource.svelte';

export interface Input {
  readonly image: string;
  readonly owner: string;
  order: SortOrder;
}

type Draft = { kind: 'reply' | 'edit'; comment: CommentItem };

export class Comments {
  private readonly imageId: string;
  private readonly creation = mutation(
    ({ content, parent }: { content: string; parent?: string }) =>
      ApiClient.comment.createComment(this.imageId, content, parent),
  ).pipe(
    success((comment) => {
      this._list.insert(comment);
    }),
    failure(report),
  );
  private readonly update = mutation(
    ({ id, content }: { id: string; content: string }) =>
      ApiClient.comment.updateComment(id, content),
  ).pipe(
    key(({ id }) => id),
    success((_value, { id, content }) => {
      this._list.patch(id, {
        content,
        displayContent: content,
        isEdited: true,
      });
    }),
    failure(report),
  );
  private readonly deletion = mutation((id: string) =>
    ApiClient.comment.deleteComment(id),
  ).pipe(
    key((id) => id),
    ignore(),
    success((_value, id) => {
      this._list.patch(id, { isDeleted: true });
    }),
    failure(report),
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
  private _draft = $state.raw<Draft | null>(null);
  text = $state('');
  private _hasLoaded = $state(false);
  private _total = $state(0);
  private _loadedPages = 0;

  constructor(private readonly input: Input) {
    this.imageId = input.image;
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

  get draft(): Draft | null {
    return this._draft;
  }

  get replyingTo(): CommentItem | null {
    return this._draft?.kind === 'reply' ? this._draft.comment : null;
  }

  get editingComment(): CommentItem | null {
    return this._draft?.kind === 'edit' ? this._draft.comment : null;
  }

  can(comment: CommentItem) {
    const author = account.is(comment.author?.id);
    const live = !comment.isDeleted;
    return {
      edit: author && live && comment.editable.timestamp * 1000 > Date.now(),
      remove: live && (author || account.is(this.input.owner)),
    };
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
  async submit(): Promise<void> {
    const value = this.text.trim();
    if (!value || this.saving) return;
    const draft = this._draft;
    try {
      if (draft?.kind === 'edit') {
        await this.update({ id: draft.comment.id, content: value });
      } else {
        await this.creation({ content: value, parent: draft?.comment.id });
      }
      if (draft === this._draft) this.clear();
    } catch {}
  }
  deleting(id: string) {
    return this.deletion.has(id);
  }
  deleteComment(id: string) {
    return this.deletion(id);
  }
  cancel(): void {
    this.clear();
  }

  startReply(comment: CommentItem): void {
    this._draft = { kind: 'reply', comment };
  }

  startEdit(comment: CommentItem): void {
    this._draft = { kind: 'edit', comment };
    this.text = comment.content.decodeHtmlEntities();
  }

  private clear(): void {
    this._draft = null;
    this.text = '';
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
