import { ApiClient } from '@slink/api';
import type { ImageFilter, ImageParams } from '@slink/feature/Image';

import { bindRequestState } from '#lib/utils/store/bindRequestState.svelte.js';
import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';

import { ReactiveState } from '@slink/api/ReactiveState';
import type { Tag } from '@slink/api/Resources/TagResource';
import type { ImageListingItem } from '@slink/api/Response';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

import { type Store, images } from '@slink/lib/state/entity';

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
  private _prevImageId: string;
  private readonly _store: Store<ImageListingItem>;

  private _image: ImageData = $state()!;
  private _imageTags: Tag[] = $state([]);
  private _imageCollections: CollectionReference[] = $state([]);

  private _unsignedParams: Partial<ImageParams> = $state({});
  private _selectedFilter: ImageFilter = $state('none');

  private _actionBarImage: ActionBarImage = $state()!;

  private readonly _tags = $derived.by(
    () => this._store.edit(this._image.id)?.tags ?? this._imageTags,
  );
  private readonly _collections = $derived.by(
    () =>
      this._store.edit(this._image.id)?.collections ?? this._imageCollections,
  );

  private _description = bindRequestState(
    ReactiveState((imageId: string, description: string) =>
      ApiClient.image.updateDetails(imageId, { description }),
    ),
  );

  private _alt = bindRequestState(
    ReactiveState((imageId: string, alt: string) =>
      ApiClient.image.updateDetails(imageId, { alt }),
    ),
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
    this._store = images();

    const data = config.getData();
    this._image = data.image;
    this._imageTags = data.imageTags ?? [];
    this._imageCollections = data.image.collections ?? [];
    this._prevImageId = data.image.id;
    this._actionBarImage = buildActionBarImage(
      this._image,
      this._imageTags,
      this._imageCollections,
    );

    $effect(() => {
      const next = this._config.getData();

      if (next.image.id !== this._prevImageId) {
        this._prevImageId = next.image.id;
        this._image = next.image;
        this._imageTags = next.imageTags ?? [];
        this._imageCollections = next.image.collections ?? [];
      }
    });

    $effect(() => {
      this._actionBarImage = buildActionBarImage(
        this._image,
        this.imageTags,
        this.imageCollections,
      );
    });

    $effect(() => {
      if (this._actionBarImage.isPublic !== this._image.isPublic) {
        this._image = {
          ...this._image,
          isPublic: this._actionBarImage.isPublic,
        };
      }
    });

    $effect(() => {
      return () => {
        this._description.dispose();
        this._alt.dispose();
      };
    });
  }

  get image(): ImageData {
    return this._image;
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
    return !this._store.has(this._image.id);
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
    return this._description.isLoading;
  }

  get altIsLoading(): boolean {
    return this._alt.isLoading;
  }

  handleImageSizeChange = (value?: Partial<ImageParams>): void => {
    this._unsignedParams = value ?? {};
  };

  handleFilterChange = (filter: ImageFilter): void => {
    this._selectedFilter = filter;
  };

  handleSaveDescription = async (description: string): Promise<void> => {
    await this._description.run(this._image.id, description);

    if (this._description.error) {
      printErrorsAsToastMessage(this._description.error);
      return;
    }

    this._image = { ...this._image, description };
  };

  handleSaveAlt = async (alt: string): Promise<void> => {
    await this._alt.run(this._image.id, alt);

    if (this._alt.error) {
      printErrorsAsToastMessage(this._alt.error);
      return;
    }

    this._image = { ...this._image, alt };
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
