<script lang="ts">
  import {
    actionButtonVariants,
    iconSizeVariants,
  } from '@slink/feature/Image/Actions/actions.theme';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import {
    ButtonGroupItem,
    DropdownSimple,
    DropdownSimpleGroup,
  } from '@slink/ui/components';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  interface Props {
    children: Snippet;
  }

  let { children }: Props = $props();

  const context = use(Actions);
  const { actions } = context;

  const iconClass = $derived(iconSizeVariants({ layout: context.layout }));
</script>

<DropdownSimple bind:open={actions.overlays.overflow}>
  {#snippet trigger(triggerProps)}
    <ButtonGroupItem
      {...triggerProps}
      variant="default"
      size="md"
      class={actionButtonVariants({ layout: context.layout })}
      aria-label="Image actions"
    >
      <Icon icon="lucide:ellipsis" class={iconClass} />
    </ButtonGroupItem>
  {/snippet}
  <DropdownSimpleGroup>
    {@render children()}
  </DropdownSimpleGroup>
</DropdownSimple>
