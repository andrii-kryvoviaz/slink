import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionResponse } from '@slink/api/Response';

import { context, use } from '@slink/lib/state';
import { type Payload, mutation } from '@slink/lib/state/core/mutation.svelte';
import { Collections, Images } from '@slink/lib/state/entity';
import type { Batch } from '@slink/lib/state/upload/Batch.svelte';
import { Queue } from '@slink/lib/state/upload/Queue.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { navigateToUrl } from '@slink/utils/navigation';
import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';
import { routes } from '@slink/utils/url';

export type Target =
  | { kind: 'none' }
  | { kind: 'available'; id: string; collection: CollectionResponse }
  | { kind: 'unavailable'; id: string };

export interface Input {
  readonly target: Target;
  readonly authenticated: boolean;
  readonly guests: boolean;
  readonly public: boolean;
}

export const Input = context<Input>();

interface Collection {
  id: string;
  name: string;
}

export class Uploader {
  private readonly access = use(Input);
  private readonly queue = use(Queue);
  private readonly images = use(Images);
  private readonly catalog = use(Collections);
  private batch: Batch | null = $state.raw(null);
  private created: Collection | null = $state(null);
  readonly target: Target;
  tags: Tag[] = $state([]);
  collections: CollectionResponse[] = $state([]);

  private readonly create = mutation(
    async ({
      signal,
      name,
      batch,
    }: Payload<{ name: string; batch: Batch }>) => {
      signal.throwIfAborted();
      const ids = batch.ids;
      const collection = await this.catalog.create({
        name: name.trim() || 'Unnamed',
      });
      if (this.batch === batch)
        this.created = { id: collection.id, name: collection.name };
      await this.assign(collection, ids, batch);
      if (this.batch !== batch) return null;
      return this.created;
    },
    {
      error: (error, { batch }) => {
        if (this.batch === batch) this.report(error);
      },
    },
  );
  private readonly upload = mutation(
    ({ batch }: { batch: Batch }) => this.queue.run(batch),
    {
      key: ({ batch }) => batch,
      success: async (_completed, { batch }) => {
        if (this.batch !== batch) return;
        if (batch.failed.length && !this.multiple) {
          this.report(batch.failed[0].errorDetails);
          return;
        }
        if (!batch.failed.length && batch.completed.length)
          await this.finish(batch);
      },
    },
  );

  constructor() {
    this.target = this.access.target;
    if (this.target.kind === 'available')
      this.collections = [this.target.collection];
  }

  get uploads() {
    return this.batch?.items ?? [];
  }
  get multiple() {
    return this.uploads.length > 1;
  }
  get pending() {
    return this.batch?.pending ?? false;
  }
  get completed() {
    return this.batch?.completed.length ?? 0;
  }
  get failed() {
    return this.batch?.failed.length ?? 0;
  }
  get settled() {
    return !this.pending;
  }
  get single() {
    if (this.multiple || !this.pending) return null;
    return this.uploads[0] ?? null;
  }
  get disabled() {
    return (
      this.pending ||
      this.multiple ||
      this.target.kind === 'unavailable' ||
      (!this.access.authenticated && !this.access.guests)
    );
  }
  get success() {
    return (
      !this.access.authenticated &&
      !this.multiple &&
      !this.access.public &&
      this.completed > 0
    );
  }
  get collection() {
    return this.created;
  }
  get saving() {
    return this.create.pending;
  }
  get banner() {
    return (
      this.multiple &&
      this.access.authenticated &&
      !this.collections.length &&
      this.target.kind === 'none' &&
      this.completed > 0 &&
      this.settled
    );
  }
  get history() {
    return this.multiple && this.access.authenticated;
  }

  async start(files: File[]) {
    if (this.disabled || !files.length) return;
    const batch = this.queue.create(files, {
      tagIds: this.tags.map((tag) => tag.id),
      collectionIds: this.collections.map((collection) => collection.id),
    });
    this.batch = batch;
    this.created = null;
    try {
      await this.upload({ batch });
    } catch {}
  }

  cancel() {
    this.batch?.cancel();
    this.reset();
  }

  reset() {
    this.batch = null;
    this.created = null;
  }

  async retry() {
    const batch = this.batch;
    if (!batch || this.pending || this.create.pending || !batch.failed.length)
      return;
    const collection = this.created;
    const completed = await this.queue.run(batch, { retry: true });
    if (collection) {
      await this.assign(
        collection,
        completed.flatMap((item) => (item.result ? [item.result.id] : [])),
        batch,
      );
    }
  }

  async combine(name: string) {
    const batch = this.batch;
    if (!batch?.ids.length || this.pending || this.create.pending) return null;
    if (this.created) return this.created;
    try {
      return await this.create({ name, batch });
    } catch {
      return null;
    }
  }

  async view() {
    await navigateToUrl(routes.general.history);
  }
  async open() {
    if (this.created)
      await navigateToUrl(routes.collection.detail(this.created.id));
  }

  private async assign(collection: Collection, ids: string[], batch: Batch) {
    if (!ids.length) return;
    try {
      const result = await this.images.reassign(
        ids.map((id) => ({ id })),
        () => ({ collections: [collection] }),
      );
      if (this.batch === batch && result.failed.length)
        toast.error(messages.collection.failedToAddImages);
    } catch (error) {
      if (this.images.active && this.batch === batch) this.report(error);
    }
  }

  private async finish(batch: Batch) {
    if (!this.access.authenticated) {
      if (this.access.public) await navigateToUrl(routes.general.explore);
      return;
    }
    if (this.target.kind === 'available') {
      await navigateToUrl(routes.collection.detail(this.target.id));
    } else if (this.multiple) {
      const id = batch.options.collectionIds[0];
      if (id) await navigateToUrl(routes.collection.detail(id));
    } else {
      const id = batch.completed[0]?.result?.id;
      if (id) await navigateToUrl(routes.image.info(id));
    }
  }

  private report(error: unknown) {
    printErrorsAsToastMessage(
      error instanceof Error ? error : new Error(String(error)),
    );
  }
}
