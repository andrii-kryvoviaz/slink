// @wc-ignore-file
import type { Attachment } from 'svelte/attachments';

import { context } from '@slink/lib/state';

import { Key } from '@slink/utils/ui';

import type { FilterSize, FilterVariant } from './filter.theme';

type KeyboardHandler = (event: KeyboardEvent) => void;

export interface FilterContainerContext {
  variant: FilterVariant;
  size: FilterSize;
  disabled: () => boolean;
}

export const Container = context<FilterContainerContext>();

export interface FilterSearchAccessors {
  getSearchTerm: () => string;
  setSearchTerm: (value: string) => void;
  getOpen: () => boolean;
  setOpen: (value: boolean) => void;
  autocomplete: boolean;
  onEnter?: () => KeyboardHandler | undefined;
  onEscape?: () => KeyboardHandler | undefined;
  onArrowDown?: () => KeyboardHandler | undefined;
  onArrowUp?: () => KeyboardHandler | undefined;
  onBackspaceEmpty?: () => KeyboardHandler | undefined;
}

export class Search {
  #accessors: FilterSearchAccessors;
  #input?: HTMLInputElement;

  constructor(accessors: FilterSearchAccessors) {
    this.#accessors = accessors;
  }

  get autocomplete() {
    return this.#accessors.autocomplete;
  }

  get searchTerm() {
    return this.#accessors.getSearchTerm();
  }

  set searchTerm(value: string) {
    this.#accessors.setSearchTerm(value);
  }

  get open() {
    return this.#accessors.getOpen();
  }

  set open(value: boolean) {
    this.#accessors.setOpen(value);
  }

  input: Attachment<HTMLInputElement> = (element) => {
    this.#input = element;
    return () => (this.#input = undefined);
  };

  focus() {
    this.#input?.focus();
  }

  blur() {
    this.#input?.blur();
  }

  clear() {
    this.searchTerm = '';
    this.focus();
  }

  handleKeydown(event: KeyboardEvent) {
    const handler = this.#resolveHandler(event);
    handler?.(event);
  }

  #resolveHandler(event: KeyboardEvent): KeyboardHandler | undefined {
    const a = this.#accessors;
    switch (event.key) {
      case Key.Enter:
        return a.onEnter?.();
      case Key.Escape:
        return a.onEscape?.();
      case Key.ArrowDown:
        return a.onArrowDown?.();
      case Key.ArrowUp:
        return a.onArrowUp?.();
      case Key.Backspace:
        return this.searchTerm ? undefined : a.onBackspaceEmpty?.();
      default:
        return undefined;
    }
  }
}

export const Current = context<Search | null>(null);
