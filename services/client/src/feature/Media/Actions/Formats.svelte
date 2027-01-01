<script lang="ts">
  import { DropdownSimpleItem, DropdownSimpleSub } from '@slink/ui/components';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import {
    effectiveFormat,
    offeredFormats,
  } from '../ShareFormat/shareFormats.language';
  import { State } from './State.svelte';

  const actions = use(State);

  const formats = $derived(offeredFormats(actions.item.type));
  const marked = $derived(effectiveFormat(actions.format, actions.item.type));
</script>

<DropdownSimpleSub>
  {#snippet icon()}
    <Icon icon="tabler:link" class="h-4 w-4" />
  {/snippet}
  {#snippet label()}
    <span>Copy link</span>
  {/snippet}
  {#each formats as format (format.id)}
    <DropdownSimpleItem on={{ click: () => actions.choose(format.id) }}>
      {#snippet icon()}
        <Icon icon={format.icon} class="h-4 w-4" />
      {/snippet}
      <span class="flex items-center justify-between gap-2">
        <span>{format.label}</span>
        {#if marked === format.id}
          <Icon icon="lucide:check" class="h-4 w-4 shrink-0" />
        {/if}
      </span>
    </DropdownSimpleItem>
  {/each}
</DropdownSimpleSub>
