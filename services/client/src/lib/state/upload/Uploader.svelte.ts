import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionItem } from '@slink/api/Response';

import type { Format } from '@slink/lib/settings/Type/MediaFormat';
import { use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, key, success } from '@slink/lib/state/core/operation';
import { Collections, Library } from '@slink/lib/state/entity';
import type { Batch } from '@slink/lib/state/upload/Batch.svelte';
import { Queue } from '@slink/lib/state/upload/Queue.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { navigateToUrl } from '@slink/utils/navigation';
import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';
import { routes } from '@slink/utils/url';

export type Target =
  | { kind: 'none' }
  | { kind: 'available'; id: string; collection: CollectionItem }
  | { kind: 'unavailable'; id: string };

export interface Input {
  readonly target: Target;
  readonly authenticated: boolean;
  readonly guests: boolean;
  readonly public: boolean;
  readonly formats: Format[];
}

interface Collection {
  id: string;
  name: string;
}

export class Uploader {
  private readonly queue = use(Queue);
  private readonly library = use(Library);
  private readonly catalog = use(Collections);
  private batch: Batch | null = $state.raw(null);
  private created: Collection | null = $state(null);
  readonly target: Target;
  tags: Tag[] = $state([]);
  collections: CollectionItem[] = $state([]);

  private readonly create = mutation(
    async ({ name, batch }: { name: string; batch: Batch }, { signal }) => {
      signal.throwIfAborted();
      const ids = batch.ids;
      const { id, collection } = await this.catalog.create({
        name: name.trim() || 'Unnamed',
      });
      const created = { id, name: collection.name };
      if (this.batch === batch) this.created = created;
      await this.assign(created, ids, batch);
      if (this.batch !== batch) return null;
      return this.created;
    },
  ).pipe(
    failure((error, { batch }) => {
      if (this.batch === batch) this.report(error);
    }),
  );
  private readonly upload = mutation(({ batch }: { batch: Batch }) =>
    this.queue.run(batch),
  ).pipe(
    key(({ batch }) => batch),
    success(async (_completed, { batch }) => {
      if (this.batch !== batch) return;
      if (batch.failed.length && !this.multiple) {
        this.report(batch.failed[0].error);
        this.reset();
        return;
      }
      if (!batch.failed.length && batch.completed.length)
        await this.finish(batch);
    }),
  );

  constructor(private readonly access: Input) {
    this.target = access.target;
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
    if (this.multiple) return null;
    return this.uploads[0] ?? null;
  }
  get disabled() {
    return (
      this.batch !== null ||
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
      formats: this.access.formats,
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
      await this.assign(collection, completed, batch);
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
      const result = await this.library.collections(
        ids.map((id) => ({ id })),
        { added: [collection], removed: [] },
      );
      if (this.batch === batch && result.failed.length)
        toast.error(messages.collection.failedToAddMedia);
    } catch (error) {
      if (this.library.active && this.batch === batch) this.report(error);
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
      const id = batch.ids[0];
      if (id) await navigateToUrl(routes.media.info(id));
    }
  }

  private report(error: unknown) {
    printErrorsAsToastMessage(
      error instanceof Error ? error : new Error(String(error)),
    );
  }
}
