import type { PickerCreate } from '@slink/ui/components/picker';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionResponse } from '@slink/api/Response';

import {
  type PickerCatalog,
  createCollectionCatalog,
  createTagCatalog,
} from '@slink/lib/state/PickerCatalog.svelte';
import { firstViolationMessage } from '@slink/lib/utils/api/firstViolationMessage';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';
import { toast } from '@slink/lib/utils/ui/toast-sonner.svelte';

interface UploadPickerDeps<TItem extends { id: string }> {
  selected: () => TItem[];
  onChange: (items: TItem[]) => void;
  matches: (item: TItem, name: string) => boolean;
  createFallbackMessage: string;
}

class UploadPickerState<TItem extends { id: string }> {
  open = $state(false);
  creating = $state(false);
  initialName = $state('');

  constructor(
    readonly catalog: PickerCatalog<TItem>,
    private readonly _deps: UploadPickerDeps<TItem>,
  ) {}

  setOpen = (open: boolean) => {
    this.open = open;
    if (open) this.catalog.load();
  };

  toggle = (item: TItem) => {
    const selected = this._deps.selected();
    const isSelected = selected.some((i) => i.id === item.id);

    if (isSelected) {
      this._deps.onChange(selected.filter((i) => i.id !== item.id));
    } else {
      this._deps.onChange([...selected, item]);
    }
  };

  detach = (id: string) => {
    this._deps.onChange(this._deps.selected().filter((i) => i.id !== id));
  };

  private attach = (item: TItem) => {
    this._deps.onChange([...this._deps.selected(), item]);
  };

  created = (item: TItem) => {
    this.catalog.addItem(item);
    this.attach(item);
  };

  readonly create: PickerCreate = {
    instant: async (name) => {
      try {
        this.attach(await this.catalog.create(name));
      } catch (error) {
        toast.error(
          firstViolationMessage(error, this._deps.createFallbackMessage),
        );
        throw error;
      }
    },
    exists: (name) =>
      this.catalog.items.some((item) => this._deps.matches(item, name)),
    detailed: (name) => {
      this.open = false;
      this.initialName = name;
      this.creating = true;
    },
  };
}

export const createUploadTagPicker = (deps: {
  selected: () => Tag[];
  onChange: (tags: Tag[]) => void;
}) =>
  new UploadPickerState<Tag>(createTagCatalog(), {
    ...deps,
    matches: (tag, name) => tag.isRoot && tag.name === name,
    createFallbackMessage: messages.tag.failedToCreate,
  });

export const createUploadCollectionPicker = (deps: {
  selected: () => CollectionResponse[];
  onChange: (collections: CollectionResponse[]) => void;
}) =>
  new UploadPickerState<CollectionResponse>(createCollectionCatalog(), {
    ...deps,
    matches: (collection, name) => collection.name === name,
    createFallbackMessage: messages.collection.failedToCreate,
  });
