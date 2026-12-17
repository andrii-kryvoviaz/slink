<script lang="ts" generics="T extends { id: string }">
  import { Overlay } from '@slink/ui/components/popover';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';

  import { mutation } from '@slink/lib/state/core/mutation.svelte';
  import { firstViolationMessage } from '@slink/lib/utils/api/firstViolationMessage';
  import { toast } from '@slink/lib/utils/ui/toast-sonner.svelte';

  import Item from './picker-item.svelte';
  import List from './picker-list.svelte';
  import {
    type PickerColor,
    pickerHeaderCloseTheme,
    pickerHeaderTheme,
    pickerHeaderTitleTheme,
  } from './picker.theme';
  import type { Binding, Control, Dialog, Query } from './picker.types';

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
    createFooter,
    onChange,
  }: Props = $props();

  let term = $state('');
  let creation = $state<{ name: string } | null>(null);
  let revision = 0;
  const results = query(() => (open ? term : null));
  const adding = mutation(
    ({ name }: { name: string; version: number }) => create(name),
    {
      success: (item, { version }) => {
        created(item);
        if (version === revision) search('');
      },
      error: (cause) => {
        toast.error(firstViolationMessage(cause, failure));
      },
    },
  );
  $effect(() => adding.close);

  function search(next: string) {
    revision++;
    term = next;
  }

  function change(next: boolean) {
    if (next && !open) onOpen?.();
    if (!next && !creation) search('');
    open = next;
  }

  function close() {
    search('');
    open = false;
  }

  function resume() {
    creation = null;
    search('');
    open = true;
  }

  function created(item: T) {
    results.add(item);
    if (!selection && !value?.some(({ id }) => id === item.id)) {
      onChange?.([...(value ?? []), item]);
    }
  }

  async function instant(name: string) {
    await adding({ name, version: revision });
  }

  function toggle(item: T) {
    if (selection) {
      void selection.toggle(item);
      return;
    }
    const items = value ?? [];
    if (items.some(({ id }) => id === item.id)) {
      onChange?.(items.filter(({ id }) => id !== item.id));
    } else {
      onChange?.([...items, item]);
    }
  }
</script>

{#snippet list()}
  {#if title}
    <div class={pickerHeaderTheme()}>
      <span class={pickerHeaderTitleTheme()}>{@render title()}</span>
      <button
        type="button"
        class={pickerHeaderCloseTheme()}
        onclick={close}
        aria-label="Close"
      >
        <Icon icon="lucide:x" class="h-4 w-4" />
      </button>
    </div>
  {/if}
  <List
    bind:term={() => term, search}
    items={results.items}
    isLoading={results.loading}
    {variant}
    {color}
    searchPlaceholder="Search"
    {emptyCaption}
    {createFooter}
    create={results.error
      ? undefined
      : {
          instant: selection ? undefined : instant,
          exists: (name) => results.items.some((item) => matches(item, name)),
          detailed: (name) => {
            creation = { name };
            open = false;
          },
        }}
  >
    {#snippet children({ item, highlighted })}
      <Item
        selected={selection?.state(item.id) ??
          value?.some(({ id }) => id === item.id)}
        isToggling={selection?.pending?.(item.id)}
        disabled={disabled || selection?.pending?.(item.id)}
        {variant}
        {color}
        {highlighted}
        onclick={() => toggle(item)}
      >
        {@render label(item)}
        {#snippet subtext()}{@render detail?.(item)}{/snippet}
      </Item>
    {/snippet}
  </List>
  {#if results.error && !results.loading}
    <p role="alert" class="text-danger px-3 py-2 text-sm">{failure}</p>
  {/if}
{/snippet}

<Overlay
  bind:open={() => open, change}
  variant="floating"
  size="none"
  rounded="xl"
  triggerClass={hidden ? 'hidden' : undefined}
  triggerProps={{ child: trigger, disabled }}
  {contentProps}
>
  {#if panel}
    {@render panel(list, close)}
  {:else}
    {@render list()}
  {/if}
</Overlay>

{@render dialog({
  open: creation !== null,
  name: creation?.name ?? '',
  created,
  close: resume,
})}
