<script lang="ts">
  import {
    ActionPopoverContent,
    ActionPopoverRoot,
    ActionPopoverTrigger,
  } from '@slink/ui/components/action-popover';
  import type { Component, Snippet } from 'svelte';

  import { fly } from 'svelte/transition';

  import { use } from '@slink/lib/state';

  import { Mounted } from '@slink/utils/ui/mounted.svelte';

  import ExpirationDetail from './ExpirationDetail.svelte';
  import List from './List.svelte';
  import PasswordDetail from './PasswordDetail.svelte';
  import UnpublishDetail from './UnpublishDetail.svelte';
  import { Panel, type View } from './panel.svelte';

  interface Props {
    trigger: Snippet;
    triggerClass?: string;
    triggerLabel?: string;
    open?: boolean;
    side?: 'top' | 'bottom' | 'left' | 'right';
    align?: 'start' | 'center' | 'end';
    sideOffset?: number;
    width?: string;
    intro?: Snippet;
    header?: Snippet;
    introActive?: boolean;
    unpublishable?: boolean;
  }

  let {
    trigger,
    triggerClass,
    triggerLabel = 'Configure share',
    open = $bindable(false),
    side = 'bottom',
    align = 'end',
    sideOffset = 8,
    width = 'w-max min-w-72 max-w-[22rem] p-2',
    intro,
    header,
    introActive = false,
    unpublishable = false,
  }: Props = $props();

  const mounted = new Mounted();

  const panel = use(Panel, {
    get unpublishable() {
      return unpublishable;
    },
    close: () => (open = false),
  });

  const details = {
    expiration: ExpirationDetail,
    password: PasswordDetail,
    unpublish: UnpublishDetail,
  } as const satisfies Record<Exclude<View, 'list'>, Component>;
</script>

{#if !mounted.current}
  {@render trigger()}
{:else}
  <ActionPopoverRoot
    bind:open={
      () => open,
      (next) => {
        if (!next) panel.back();
        open = next;
      }
    }
  >
    <ActionPopoverTrigger class={triggerClass} aria-label={triggerLabel}>
      {@render trigger()}
    </ActionPopoverTrigger>
    <ActionPopoverContent {side} {align} {sideOffset} {width}>
      {#if introActive && intro}
        <div in:fly|local={{ x: -6, duration: 120 }}>
          {@render intro()}
        </div>
      {:else if panel.view === 'list'}
        <List {header} />
      {:else}
        {@const Detail = details[panel.view]}
        <Detail />
      {/if}
    </ActionPopoverContent>
  </ActionPopoverRoot>
{/if}
