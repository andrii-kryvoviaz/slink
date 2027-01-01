import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
import { routes } from '#lib/utils/url/routes/index.js';

import type { MediaItem, ShareResponse } from '@slink/api/Response';

import type { ShareFormat } from '@slink/lib/settings';
import { use } from '@slink/lib/state';
import { Copy } from '@slink/lib/state/core/copy.svelte';
import { type Read, resource } from '@slink/lib/state/core/resource.svelte';
import { Shares } from '@slink/lib/state/shares.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { copyWithFormat } from '../ShareFormat/copyWithFormat';

export interface Input {
  readonly item: MediaItem;
}

export class Link {
  private readonly shares = use(Shares);
  private readonly share: Read<ShareResponse>;
  private readonly action = use(Copy<ShareFormat>, {
    write: (format) => this.write(format),
  });

  constructor(private readonly input: Input) {
    this.share = resource(
      () => input.item.id,
      (_signal, id) => this.shares.issue({ type: 'media', id }),
    );
  }

  get pending(): boolean {
    return this.share.pending;
  }

  get copying(): boolean {
    return this.action.copying;
  }

  get copied(): boolean {
    return this.action.copied;
  }

  copy = (format: ShareFormat): Promise<void> => this.action.copy(format);

  private write(format: ShareFormat): Promise<boolean> {
    const { item } = this.input;
    const { fileName } = item.media;

    return copyWithFormat(item, format, this.shares, {
      alt: fileName,
      content: () => routes.media.view(fileName, { absolute: true }),
      share: () => this.resolve(item.id),
    });
  }

  private readonly resolve = async (id: string): Promise<string> => {
    const outcome = await this.share.run();
    if (outcome.kind === 'failure') {
      return this.fail(outcome.error);
    }

    if (outcome.kind === 'cancelled' || id !== this.input.item.id) {
      throw new DOMException('Share cancelled', 'AbortError');
    }

    return this.shares.publish({ share: outcome.value }).catch(this.fail);
  };

  private readonly fail = (cause: unknown): never => {
    if (this.shares.active) {
      toast.error(messages.media.failedToGenerateShareLink);
    }

    throw cause;
  };
}
