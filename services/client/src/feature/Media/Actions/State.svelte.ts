import type { Action } from '@slink/ui/components/control';

import { guard } from '#lib/utils/http/downloadByLink.js';
import { page } from '$app/state';

import type { MediaItem } from '@slink/api/Response';

import { type ShareFormat, features } from '@slink/lib/settings';
import { use } from '@slink/lib/state';
import { Confirm } from '@slink/lib/state/core/confirm.svelte';
import { command } from '@slink/lib/state/core/mutation.svelte';
import { Library } from '@slink/lib/state/entity';

import { Link } from '../Link/Link.svelte';

export interface Input {
  readonly item: MediaItem;
}

export class State {
  readonly media: ReturnType<Library['item']>;
  readonly link: Link;
  readonly removal = use(Confirm<boolean>, {
    target: () => this.item.id,
    option: false,
    run: (preserve) => this.media.remove(preserve),
  });

  readonly copy: Action;
  readonly download: Action = guard();
  readonly toggle: Action;

  constructor(private readonly input: Input) {
    const media = use(Library).item(() => input.item.id);
    const link = use(Link, input);

    this.media = media;
    this.link = link;
    this.copy = command(() => link.copy(this.format), {
      get pending() {
        return link.pending;
      },
    });
    this.toggle = command(() => media.setPublic(!input.item.isPublic), {
      get pending() {
        return media.setPublic.pending;
      },
    });
  }

  get item(): MediaItem {
    return this.input.item;
  }

  get format(): ShareFormat {
    return page.data.settings.share.format;
  }

  get visibilityAllowed(): boolean {
    return !features.publicOnly || !this.item.isPublic;
  }

  choose = (format: ShareFormat): void => {
    page.data.settings.share.format = format;
    void this.link.copy(format);
  };
}
