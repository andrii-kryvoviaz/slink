<script lang="ts">
  import { shareCapsuleVariants } from '@slink/feature/Image/Actions/actions.theme';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  interface Props {
    children: Snippet;
  }

  let { children }: Props = $props();

  const context = use(Actions);
  const capsule = $derived(shareCapsuleVariants({ layout: context.layout }));
</script>

<div class={capsule.capsule()}>
  {@render children()}
</div>
