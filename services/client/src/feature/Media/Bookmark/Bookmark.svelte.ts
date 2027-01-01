import type { Action } from '@slink/ui/components/control';

import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';

import type { MediaItem } from '@slink/api/Response';

import { account } from '@slink/lib/auth/account.svelte';
import { use } from '@slink/lib/state';
import { Bookmarks } from '@slink/lib/state/bookmarks.svelte';
import { command } from '@slink/lib/state/core/mutation.svelte';
import { Library } from '@slink/lib/state/entity';
import { Query } from '@slink/lib/state/entity/query';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

export interface Input {
  readonly item: MediaItem;
}

export class Bookmark {
  readonly toggle: Action;

  private readonly _model = use(Bookmarks);
  private readonly _status = $derived.by(() => {
    const { item } = this._input;
    return this._model.view(item.id, item);
  });

  constructor(private readonly _input: Input) {
    new Query(use(Library).store, () => _input.item.id);

    const pending = () => this.pending;
    this.toggle = command(() => this.flip(), {
      get pending() {
        return pending();
      },
    });
  }

  get saved(): boolean {
    return this._status.isBookmarked;
  }

  get count(): number {
    return this._status.bookmarkCount ?? 0;
  }

  get pending(): boolean {
    return this._status.pending;
  }

  private flip(): void {
    if (!account.signed) {
      toast.info(messages.bookmark.signInRequired);
      return;
    }

    const { id } = this._input.item;
    void this._model.set({ id, value: !this.saved, base: this._status });
  }
}
