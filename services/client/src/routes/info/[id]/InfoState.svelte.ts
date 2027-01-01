import type { ImageFilter, ImageParams } from '@slink/feature/Image';

import type { ResourceItem } from '@slink/api/Response';

import { use } from '@slink/lib/state';
import { watch } from '@slink/lib/state/core/watch.svelte';
import { Library } from '@slink/lib/state/entity';
import { Query } from '@slink/lib/state/entity/query';

import { PreviewUrl } from '@slink/utils/url';

import type { PageData } from './$types';

type ItemData = PageData['item'];

export interface InfoConfig {
  getData: () => PageData;
}

export class InfoState {
  private readonly _config: InfoConfig;
  private readonly _library = use(Library);
  private readonly _query: Query<ResourceItem>;

  private readonly _item: ItemData = $derived.by(
    () => this._config.getData().item,
  );

  readonly item: ItemData = $derived.by(() => {
    const current = this._query.store.view(this._item.id, this._item);
    if (!current || !('media' in current)) return this._item;
    return { ...this._item, ...current };
  });

  private _unsignedParams: Partial<ImageParams> = $state({});
  private _selectedFilter: ImageFilter = $state('none');

  readonly maxWidthClass: string = $derived.by(() => {
    const aspectRatio = this._item.media.width / this._item.media.height;

    if (aspectRatio > 2) {
      return 'max-w-4xl';
    }

    if (aspectRatio > 1.5) {
      return 'max-w-3xl';
    }

    if (aspectRatio > 1) {
      return 'max-w-2xl';
    }

    if (aspectRatio > 0.7) {
      return 'max-w-xl';
    }

    return 'max-w-lg';
  });

  constructor(config: InfoConfig) {
    this._config = config;
    this._query = new Query(this._library.store);

    watch(
      () => config.getData(),
      ({ item }) => this._query.seed([item]),
    );
  }

  get thumbnailPreview(): string {
    return PreviewUrl.image(this._item.media.fileName, {
      width: 320,
      format: 'webp',
    });
  }

  get removed(): boolean {
    return !this._query.store.has(this._item.id);
  }

  get selectedFilter(): ImageFilter {
    return this._selectedFilter;
  }

  get unsignedParams(): Partial<ImageParams> {
    return this._unsignedParams;
  }

  resize = (value?: Partial<ImageParams>): void => {
    this._unsignedParams = value ?? {};
  };

  handleFilterChange = (filter: ImageFilter): void => {
    this._selectedFilter = filter;
  };
}
