import type { Hinted, TooltipLook } from '@slink/ui/components/tooltip';
import type { Component, Snippet } from 'svelte';

import type { AriaAttributes } from 'svelte/elements';

import { context } from '@slink/lib/state';

import type { Place } from './panels.svelte';
import Plain from './plain/item.svelte';

export interface Action {
  (): unknown;
  readonly pending?: boolean;
}

export type Tone = 'default' | 'primary' | 'danger';
export type Scheme = 'default' | 'dark';

export interface State {
  readonly tone: Tone;
  readonly pressed?: boolean;
  readonly pending: boolean;
  readonly done: boolean;
}

export type Attributes = AriaAttributes & {
  id?: string;
  class?: string;
  href?: string;
  download?: string;
  disabled?: boolean;
  onclick?: (event: Event) => void;
  [data: `data-${string}`]: unknown;
};

export interface Face extends Hinted {
  label: string;
  attributes: Attributes;
  children: Snippet;
}

export interface Group {
  readonly Frame: Component<{ class?: string; children: Snippet }>;
  readonly class?: string;
  readonly surface: Surface;
}

export interface Surface {
  readonly Item: Component<Face>;
  readonly Caret?: Component<{ attributes: Attributes }>;
  readonly group?: Group;
  readonly place?: Place;
  readonly scheme?: Scheme;
  readonly tooltip?: TooltipLook;
  readonly labelled?: boolean;
  readonly spinner?: boolean;
  item?(state: State): string;
  icon(state: State): string;
  count?(state: State): string;
}

export const Current = context<State>();
export const Surface = context<Surface>({
  Item: Plain,
  spinner: true,
  icon: () => 'h-4 w-4',
});
