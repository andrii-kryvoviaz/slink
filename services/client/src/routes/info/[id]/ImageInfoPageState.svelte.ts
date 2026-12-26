import type { ImageFilter, ImageParams } from '@slink/feature/Image';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { MediaItem, ResourceItem } from '@slink/api/Response';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

import { use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, key, report } from '@slink/lib/state/core/operation';
import { watch } from '@slink/lib/state/core/watch.svelte';
import { Images } from '@slink/lib/state/entity';
import { Query } from '@slink/lib/state/entity/query';

import { PreviewUrl } from '@slink/utils/url';

import type { PageData } from './$types';

type ImageData = PageData['image'];

type ActionBarImage = {
  id: string;
  fileName: string;
  isPublic: boolean;
  collectionIds: string[];
  collections: CollectionReference[];
  tagIds: string[];
  tags: Tag[];
};

type Text = { field: 'description' | 'alt'; value: string };

export interface ImageInfoPageConfig {
  getData: () => PageData;
}

const buildActionBarImage = (
  image: ImageData,
  tags: Tag[],
  collections: CollectionReference[],
): ActionBarImage => ({
  id: image.id,
  fileName: image.fileName,
  isPublic: image.isPublic,
  collectionIds: collections.map((c) => c.id),
  collections,
  tagIds: tags.map((t) => t.id),
  tags,
});

export class ImageInfoPageState {
  private readonly _config: ImageInfoPageConfig;
  private readonly _images = use(Images);
  private readonly _query: Query<ResourceItem>;

  private _image: ImageData = $derived.by(() => this._config.getData().image);
  private readonly _imageTags: Tag[] = $derived.by(
    () => this._config.getData().imageTags ?? [],
  );
  private readonly _imageCollections: CollectionReference[] = $derived.by(
    () => this._config.getData().image.collections ?? [],
  );

  private _unsignedParams: Partial<ImageParams> = $state({});
  private _selectedFilter: ImageFilter = $state('none');

  private readonly text = mutation(({ field, value }: Text) =>
    this._images.update(this._image.id, { [field]: value }),
  ).pipe(
    key(({ field }) => field),
    failure(report),
  );

  private readonly _tags = $derived.by(
    () => this._query.store.edit(this._image.id)?.tags ?? this._imageTags,
  );
  private readonly _collections = $derived.by(
    () =>
      this._query.store.edit(this._image.id)?.collections ??
      this._imageCollections,
  );

  readonly actionBarImage: ActionBarImage = $derived(
    buildActionBarImage(this.image, this.imageTags, this.imageCollections),
  );

  readonly maxWidthClass: string = $derived.by(() => {
    const aspectRatio = this._image.width / this._image.height;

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
      (next) => this._receive(next),
    );
  }

  get image(): ImageData {
    const snapshot = this._query.store.snapshot(this._image.id);
    const facts = snapshot ?? this._query.store.edit(this._image.id);
    const alt = facts && 'media' in facts ? facts.media?.alt : undefined;
    if (snapshot) {
      return {
        ...this._image,
        caption: facts?.description ?? '',
        alt: alt ?? '',
        isPublic: snapshot.isPublic,
      };
    }
    return {
      ...this._image,
      caption: facts?.description ?? this._image.caption,
      alt: alt ?? this._image.alt,
      isPublic: facts?.isPublic ?? this._image.isPublic,
    };
  }

  private _receive(data: PageData) {
    this._query.merge(data.image.id, {
      tags: data.imageTags ?? [],
      collections: data.image.collections ?? [],
      description: data.image.caption,
      media: { alt: data.image.alt },
      isPublic: data.image.isPublic,
    });
  }

  get tile(): Pick<MediaItem, 'type' | 'media'> {
    const { fileName, alt, mimeType, width, height, size } = this.image;
    const url = PreviewUrl.image(fileName, {
      width: 1600,
      format: 'webp',
    });
    return {
      type: 'image',
      media: { url, fileName, alt, mimeType, width, height, size },
    };
  }

  get thumbnailPreview(): string {
    return PreviewUrl.image(this._image.fileName, {
      width: 320,
      format: 'webp',
    });
  }

  get imageTags(): Tag[] {
    return this._tags;
  }

  get imageCollections(): CollectionReference[] {
    return this._collections;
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

  handleLicenseSaved = (license: string): void => {
    this._image = { ...this._image, license };
  };
}
