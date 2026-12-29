import type { ImageFilter, ImageParams } from '@slink/feature/Image';

import type { ResourceItem } from '@slink/api/Response';

import { use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, key, report } from '@slink/lib/state/core/operation';
import { watch } from '@slink/lib/state/core/watch.svelte';
import { Images } from '@slink/lib/state/entity';
import { Query } from '@slink/lib/state/entity/query';

import { PreviewUrl } from '@slink/utils/url';

import type { PageData } from './$types';

type ImageData = PageData['image'];

type Text = { field: 'description' | 'alt'; value: string };

export interface ImageInfoPageConfig {
  getData: () => PageData;
}

export class ImageInfoPageState {
  private readonly _config: ImageInfoPageConfig;
  private readonly _images = use(Images);
  private readonly _query: Query<ResourceItem>;

  private readonly _image: ImageData = $derived.by(
    () => this._config.getData().image,
  );

  readonly image: ImageData = $derived.by(() => {
    const current = this._query.store.view(this._image.id, this._image);
    if (!current || !('media' in current)) return this._image;
    return { ...this._image, ...current };
  });

  private _unsignedParams: Partial<ImageParams> = $state({});
  private _selectedFilter: ImageFilter = $state('none');

  private readonly text = mutation(({ field, value }: Text) =>
    this._images.update(this._image.id, { [field]: value }),
  ).pipe(
    key(({ field }) => field),
    failure(report),
  );

  readonly maxWidthClass: string = $derived.by(() => {
    const aspectRatio = this._image.media.width / this._image.media.height;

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

  constructor(config: ImageInfoPageConfig) {
    this._config = config;
    this._query = new Query(this._images.store);

    watch(
      () => config.getData(),
      ({ image }) => this._query.seed([image]),
    );
  }

  get displayPreview(): string {
    return PreviewUrl.image(this._image.media.fileName, {
      width: 1600,
      format: 'webp',
    });
  }

  get thumbnailPreview(): string {
    return PreviewUrl.image(this._image.media.fileName, {
      width: 320,
      format: 'webp',
    });
  }

  get removed(): boolean {
    return !this._query.store.has(this._image.id);
  }

  get selectedFilter(): ImageFilter {
    return this._selectedFilter;
  }

  get unsignedParams(): Partial<ImageParams> {
    return this._unsignedParams;
  }

  get descriptionIsLoading(): boolean {
    return this.text.has('description');
  }

  get altIsLoading(): boolean {
    return this.text.has('alt');
  }

  handleImageSizeChange = (value?: Partial<ImageParams>): void => {
    this._unsignedParams = value ?? {};
  };

  handleFilterChange = (filter: ImageFilter): void => {
    this._selectedFilter = filter;
  };

  handleSaveDescription = async (value: string): Promise<void> => {
    await this.text({ field: 'description', value }).catch(() => {});
  };

  handleSaveAlt = async (value: string): Promise<void> => {
    await this.text({ field: 'alt', value }).catch(() => {});
  };
}
