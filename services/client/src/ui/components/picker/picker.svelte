<script lang="ts" generics="T extends { id: string }">
  import { Overlay } from '@slink/ui/components/popover';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import Item from './picker-item.svelte';
  import List from './picker-list.svelte';
  import {
    type PickerColor,
    pickerHeaderCloseTheme,
    pickerHeaderTheme,
    pickerHeaderTitleTheme,
  } from './picker.theme';
  import type { Binding, Control, Dialog, Query } from './picker.types';
  import { Chooser } from './state.svelte';

  type Props = Binding<T> &
    Control & {
      query: (term: () => string | null) => Query<T>;
      create: (name: string) => Promise<T>;
      matches: (item: T, name: string) => boolean;
      failure: string;
      color: PickerColor;
      children: Snippet<[T]>;
      subtext?: Snippet<[T]>;
      dialog: Snippet<[Dialog<T>]>;
      emptyCaption: Snippet;
      errorCaption: Snippet;
      createFooter: Snippet;
      onChange?: (items: T[]) => void;
    };

  let {
    value,
    selection,
    open = $bindable(false),
    disabled = false,
    hidden = false,
    variant = 'popover',
    trigger,
    contentProps,
    title,
    panel,
    onOpen,
    query,
    create,
    matches,
    failure,
    color,
    children: label,
    subtext: detail,
    dialog,
    emptyCaption,
    errorCaption,
    createFooter,
    onChange,
  }: Props = $props();

  const chooser = use(Chooser<T>, {
    get value() {
      return value;
    },
    get selection() {
      return selection;
    },
    get failure() {
      return failure;
    },
    get open() {
      return open;
    },
    set open(next: boolean) {
      open = next;
    },
    query: (term) => query(term),
    create: (name) => create(name),
    onOpen: () => onOpen?.(),
    change: (items) => onChange?.(items),
  });

  const size = $derived.by(() => {
    if (panel) return 'md';
    return 'none';
  });
</script>

{#snippet list()}
  {#if title}
    <div class={pickerHeaderTheme()}>
      <span class={pickerHeaderTitleTheme()}>{@render title()}</span>
      <button
        type="button"
        class={pickerHeaderCloseTheme()}
        onclick={chooser.close}
        aria-label="Close"
      >
        <Icon icon="lucide:x" class="h-4 w-4" />
      </button>
    </div>
  {/if}
  <List
    bind:term={chooser.term}
    items={chooser.results.items}
    isLoading={chooser.results.loading}
    creating={chooser.creating}
    {variant}
    {color}
    searchPlaceholder="Search"
    {emptyCaption}
    {createFooter}
    create={chooser.results.error
      ? undefined
      : {
          instant: selection ? undefined : chooser.instant,
          exists: (name) =>
            chooser.results.items.some((item) => matches(item, name)),
          detailed: chooser.detail,
        }}
  >
    {#snippet children({ item, highlighted })}
      <Item
        selected={chooser.selection.state(item.id)}
        isToggling={chooser.selection.pending?.(item.id)}
        disabled={disabled || chooser.selection.pending?.(item.id)}
        {variant}
        {color}
        {highlighted}
        onclick={() => void chooser.selection.toggle(item)}
      >
        {@render label(item)}
        {#snippet subtext()}{@render detail?.(item)}{/snippet}
      </Item>
    {/snippet}
  </List>
  {#if chooser.results.error && !chooser.results.loading}
    <p role="alert" class="text-danger px-3 py-2 text-sm">
      {@render errorCaption()}
    </p>
  {/if}
{/snippet}

<Overlay
  bind:open={() => chooser.open, chooser.show}
  variant="floating"
  {size}
  rounded="xl"
  triggerClass={hidden ? 'hidden' : undefined}
  triggerProps={{ child: trigger, disabled }}
  {contentProps}
>
  {#if panel}
    {@render panel(list, chooser.close)}
  {:else}
    {@render list()}
  {/if}
</Overlay>

{@render dialog({
  open: chooser.draft !== null,
  name: chooser.draft ?? '',
  created: chooser.add,
  close: chooser.resume,
})}
