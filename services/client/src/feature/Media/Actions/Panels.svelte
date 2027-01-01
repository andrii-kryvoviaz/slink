<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';
  import { TagPicker } from '@slink/feature/Tag';
  import * as Control from '@slink/ui/components/control';
  import { Overlay } from '@slink/ui/components/popover';
  import type { Popover } from 'bits-ui';

  import { use } from '@slink/lib/state';

  import Removal from '../Removal/Removal.svelte';
  import { State } from './State.svelte';

  const actions = use(State);
  const panels = use(Control.Panels);

  const contentProps = $derived<Popover.ContentProps>({
    align: 'end',
    customAnchor: panels.anchor,
    onCloseAutoFocus: panels.restore,
  });
</script>

{#if panels.used}
  {#key actions.item.id}
    <CollectionPicker
      hidden
      selection={actions.media.collections}
      bind:open={
        () => panels.shown('collection'),
        (open) => panels.show('collection', open)
      }
      {contentProps}
    >
      {#snippet title()}Add to collection{/snippet}
    </CollectionPicker>
    <TagPicker
      hidden
      selection={actions.media.tags}
      bind:open={() => panels.shown('tag'), (open) => panels.show('tag', open)}
      {contentProps}
    >
      {#snippet title()}Manage tags{/snippet}
    </TagPicker>
  {/key}

  <Overlay
    bind:open={
      () => panels.shown('delete'), (open) => panels.show('delete', open)
    }
    variant="floating"
    triggerClass="hidden"
    {contentProps}
  >
    <Removal confirm={actions.removal} class="w-xs max-w-screen" />
  </Overlay>
{/if}
