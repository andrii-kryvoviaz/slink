import type { Popover } from 'bits-ui';
import type { Snippet } from 'svelte';

import type { Selection } from '@slink/lib/state/selection';

import type { PickerVariant } from './picker.theme';

export type Binding<T> =
  | { value: T[]; selection?: never }
  | { value?: never; selection: Selection<T> };

export type Anchor = Parameters<NonNullable<Popover.TriggerProps['child']>>[0];

export interface Control {
  open?: boolean;
  disabled?: boolean;
  hidden?: boolean;
  variant?: PickerVariant;
  trigger?: Popover.TriggerProps['child'];
  contentProps?: Popover.ContentProps;
  title?: Snippet;
  panel?: Snippet<[Snippet, () => void]>;
  onOpen?: () => void;
}

export interface Query<T> {
  readonly items: T[];
  readonly loading: boolean;
  readonly error: unknown;
  add(item: T): void;
}

export interface Dialog<T> {
  open: boolean;
  name: string;
  created(item: T): void;
  close(): void;
}

export interface PickerCreate {
  instant?: (name: string) => Promise<void>;
  exists?: (name: string) => boolean;
  detailed?: (name: string) => void;
}
