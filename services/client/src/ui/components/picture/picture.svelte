<script lang="ts">
  import { AspectRatio } from 'bits-ui';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Loading } from './loading.svelte';
  import { type Fit, pictureTheme } from './picture.theme';

  interface Props {
    src?: string | null;
    pending?: boolean;
    ratio: number;
    fit?: Fit;
    class?: string;
    children: Snippet;
  }

  let {
    src,
    pending = false,
    ratio,
    fit = 'natural',
    class: className,
    children,
  }: Props = $props();

  use(Loading, {
    get src() {
      return src;
    },
    get pending() {
      return pending;
    },
  });

  const aspect = $derived(Number.isFinite(ratio) && ratio > 0 ? ratio : 1);
  const frame = $derived(pictureTheme({ fit }).frame({ class: className }));
</script>

{#if fit === 'natural'}
  <AspectRatio.Root ratio={aspect} class={frame}>
    {@render children()}
  </AspectRatio.Root>
{:else}
  <div class={frame} style:--aspect={aspect}>
    {@render children()}
  </div>
{/if}
