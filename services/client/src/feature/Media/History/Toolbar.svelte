<script lang="ts">
  import { Actions } from '@slink/feature/Media';
  import * as Control from '@slink/ui/components/control';
  import * as DropdownMenu from '@slink/ui/components/dropdown-menu/index.js';
  import * as Toolbar from '@slink/ui/components/toolbar';

  interface Props {
    responsive?: boolean;
  }

  let { responsive = true }: Props = $props();

  let anchor = $state<HTMLElement>();
</script>

{#snippet share(active: boolean)}
  <Control.Group>
    <Actions.Download />
    <Actions.Copy {active} />
  </Control.Group>
{/snippet}

{#snippet edit()}
  <Actions.Collection />
  <Actions.Tag />
  <Actions.Visibility />
{/snippet}

{#snippet full(active: boolean)}
  <Control.Bar label="Media actions">
    {@render share(active)}
    {@render edit()}
    <div class="w-px h-[18px] bg-border mx-0.5"></div>
    <Actions.Delete />
  </Control.Bar>
{/snippet}

{#snippet compact(active: boolean)}
  <Control.Bar label="Media actions">
    {@render share(active)}
    <Control.Menu label="Media actions" {anchor}>
      {@render edit()}
      <DropdownMenu.Separator />
      <Actions.Delete />
    </Control.Menu>
  </Control.Bar>
{/snippet}

{#if responsive}
  <Toolbar.Tiers bind:anchor {full} {compact} />
{:else}
  {@render full(true)}
{/if}
