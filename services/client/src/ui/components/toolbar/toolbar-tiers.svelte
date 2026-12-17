<script lang="ts">
  import type { Snippet } from 'svelte';

  import type { Attachment } from 'svelte/attachments';

  import { toolbarTierVariants } from './toolbar.theme';

  interface Props {
    full: Snippet<[boolean]>;
    compact: Snippet<[boolean]>;
    compactActive?: boolean;
    anchor?: HTMLElement;
  }

  let {
    full,
    compact,
    compactActive = $bindable(false),
    anchor = $bindable(),
  }: Props = $props();

  const tiers = toolbarTierVariants();

  const observe: Attachment<HTMLElement> = (node) => {
    const observer = new ResizeObserver(([entry]) => {
      compactActive = entry.contentRect.width > 0;
    });
    observer.observe(node);

    return () => observer.disconnect();
  };
</script>

<div>
  <div class={tiers.full()}>
    {@render full(!compactActive)}
  </div>
  <div class={tiers.compact()} bind:this={anchor} {@attach observe}>
    {@render compact(compactActive)}
  </div>
</div>
