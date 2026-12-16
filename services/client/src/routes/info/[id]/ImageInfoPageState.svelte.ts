import type { ImageFilter, ImageParams } from '@slink/feature/Image';
import { untrack } from 'svelte';

import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { ImageListingItem } from '@slink/api/Response';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

import { Images } from '@slink/lib/state/entity';
import { Query } from '@slink/lib/state/entity/query';
import { use } from '@slink/lib/state/use';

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
  private _config: ImageInfoPageConfig;
  private _previous: ImageData;
  private readonly _images = use(Images);
  private readonly _query: Query<ImageListingItem>;

  private _image: ImageData = $state()!;
  private _imageTags: Tag[] = $state([]);
  private _imageCollections: CollectionReference[] = $state([]);

  private _unsignedParams: Partial<ImageParams> = $state({});
  private _selectedFilter: ImageFilter = $state('none');

  private _actionBarImage: ActionBarImage = $state()!;

  private readonly _tags = $derived.by(
    () => this._query.store.edit(this._image.id)?.tags ?? this._imageTags,
  );
  private readonly _collections = $derived.by(
    () =>
      this._query.store.edit(this._image.id)?.collections ??
      this._imageCollections,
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

    const data = config.getData();
    this._image = data.image;
    this._imageTags = data.imageTags ?? [];
    this._imageCollections = data.image.collections ?? [];
    this._previous = data.image;
    this._receive(data);
    this._actionBarImage = buildActionBarImage(
      this._image,
      this._imageTags,
      this._imageCollections,
    );

    $effect(() => {
      const next = this._config.getData();

      if (next.image !== this._previous) {
        untrack(() => this._receive(next));
        this._previous = next.image;
        this._image = next.image;
        this._imageTags = next.imageTags ?? [];
        this._imageCollections = next.image.collections ?? [];
      }
    });

    $effect(() => {
      this._actionBarImage = buildActionBarImage(
        this.image,
        this.imageTags,
        this.imageCollections,
      );
    });
  }

  get image(): ImageData {
    const snapshot = this._query.store.snapshot(this._image.id);
    const facts = snapshot ?? this._query.store.edit(this._image.id);
    const attributes = facts?.attributes;
    if (snapshot) {
      return {
        ...this._image,
        description: attributes?.description ?? '',
        alt: attributes?.alt ?? '',
        isPublic: snapshot.attributes.isPublic,
      };
    }
    return {
      ...this._image,
      description: attributes?.description ?? this._image.description,
      alt: attributes?.alt ?? this._image.alt,
      isPublic: attributes?.isPublic ?? this._image.isPublic,
    };
  }

  private _receive(data: PageData) {
    this._query.merge(data.image.id, {
      tags: data.imageTags ?? [],
      collections: data.image.collections ?? [],
      attributes: {
        description: data.image.description,
        alt: data.image.alt,
        isPublic: data.image.isPublic,
      },
    });
  }

  get displayPreview(): string {
    return PreviewUrl.image(this._image.fileName, {
      width: 1600,
      quality: 82,
      format: 'webp',
    });
  }

  get thumbnailPreview(): string {
    return PreviewUrl.image(this._image.fileName, {
      width: 320,
      quality: 50,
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

  get actionBarImage(): ActionBarImage {
    return this._actionBarImage;
  }

  set actionBarImage(value: ActionBarImage) {
    this._actionBarImage = value;
  }

  get descriptionIsLoading(): boolean {
    return this._images.pending(this._image.id);
  }

  get altIsLoading(): boolean {
    return this._images.pending(this._image.id);
  }

  handleImageSizeChange = (value?: Partial<ImageParams>): void => {
    this._unsignedParams = value ?? {};
  };

  handleFilterChange = (filter: ImageFilter): void => {
    this._selectedFilter = filter;
  };

  handleSaveDescription = async (description: string): Promise<void> => {
    const id = this._image.id;
    try {
      await this._images.update(id, { description });
    } catch (error) {
      if (this._images.active)
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        );
    }
  };

  handleSaveAlt = async (alt: string): Promise<void> => {
    const id = this._image.id;
    try {
      await this._images.update(id, { alt });
    } catch (error) {
      if (this._images.active)
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        );
    }
  };

  handleLicenseSaved = (license: string): void => {
    this._image = { ...this._image, license };
  };
}

export function createImageInfoPageState(
  config: ImageInfoPageConfig,
): ImageInfoPageState {
  return new ImageInfoPageState(config);
}
