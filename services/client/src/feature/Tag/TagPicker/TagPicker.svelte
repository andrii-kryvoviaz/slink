<script lang="ts">
  import { CreateTagDialog } from '@slink/feature/Tag';
  import { Button } from '@slink/ui/components/button';
  import {
    type Anchor,
    type Binding,
    type Control,
    Picker,
  } from '@slink/ui/components/picker';

  import Icon from '@iconify/svelte';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { use } from '@slink/lib/state';
  import { Tags } from '@slink/lib/state/entity';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';
  import { getTagLastSegment, getTagParentPath } from '@slink/lib/utils/tag';

  type Props = Binding<Tag> & Control;

  let {
    value = $bindable([]),
    selection,
    open = $bindable(false),
    disabled = false,
    variant = 'popover',
    trigger,
    ...props
  }: Props = $props();

  const catalog = use(Tags);
  const binding = $derived.by((): Binding<Tag> => {
    if (selection) return { selection };
    return { value };
  });
</script>

{#snippet anchor({ props }: Anchor)}
  <Button {...props} variant="soft-blue" rounded="full" size="sm" {disabled}>
    <Icon icon="ph:tag" class="w-3.5 h-3.5" />
    {value.length > 0 ? 'Add more' : 'Tags'}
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
  matches={(item, name) => item.isRoot && item.name === name}
  failure={messages.tag.failedToCreate}
  color="blue"
  onChange={(items) => (value = items)}
>
  {#snippet emptyCaption()}Your tags will appear here{/snippet}
  {#snippet errorCaption()}{messages.tag.failedToLoad}{/snippet}
  {#snippet createFooter()}Create tag{/snippet}
  {#snippet children(item)}{getTagLastSegment(item)}{/snippet}
  {#snippet subtext(item)}{getTagParentPath(item) || 'Root'}{/snippet}
  {#snippet dialog(dialog)}
    <CreateTagDialog
      open={dialog.open}
      initialName={dialog.name}
      onCreated={dialog.created}
      onClose={dialog.close}
    />
  {/snippet}
</Picker>
