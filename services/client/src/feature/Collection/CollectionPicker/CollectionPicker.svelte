<script lang="ts">
  import { CreateCollectionDialog } from '@slink/feature/Collection';
  import { Button } from '@slink/ui/components/button';
  import {
    type Anchor,
    type Binding,
    type Control,
    Picker,
  } from '@slink/ui/components/picker';

  import Icon from '@iconify/svelte';

  import type { CollectionItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';
  import { Collections } from '@slink/lib/state/entity';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  type Props = Binding<CollectionItem> & Control;

  let {
    value = $bindable([]),
    selection,
    open = $bindable(false),
    disabled = false,
    variant = 'popover',
    trigger,
    ...props
  }: Props = $props();

  const catalog = use(Collections);
  const binding = $derived.by((): Binding<CollectionItem> => {
    if (selection) return { selection };
    return { value };
  });
</script>

{#snippet anchor({ props }: Anchor)}
  <Button {...props} variant="soft-accent" rounded="full" size="sm" {disabled}>
    <Icon icon="ph:folder-simple" class="w-3.5 h-3.5" />
    {value.length > 0 ? 'Add more' : 'Collections'}
    <Icon icon="ph:plus" class="w-3 h-3 opacity-60" />
  </Button>
{/snippet}

<Picker
  {...binding}
  {...props}
  bind:open
  {disabled}
  {variant}
  trigger={trigger ?? anchor}
  query={(term) => catalog.query(term, { mode: 'picker' })}
  create={(name) => catalog.create({ name })}
  matches={(item, name) => item.collection.name === name}
  failure={messages.collection.failedToCreate}
  color="indigo"
  onChange={(items) => (value = items)}
>
  {#snippet emptyCaption()}Your collections will appear here{/snippet}
  {#snippet errorCaption()}{messages.collection.failedToLoad}{/snippet}
  {#snippet createFooter()}Create collection{/snippet}
  {#snippet children(item)}{item.collection.name}{/snippet}
  {#snippet dialog(dialog)}
    <CreateCollectionDialog
      open={dialog.open}
      initialName={dialog.name}
      onCreated={dialog.created}
      onClose={dialog.close}
    />
  {/snippet}
</Picker>
