<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Dropzone } from './context.svelte.js';
  import { dropzoneOverlayTheme } from './dropzone.theme';

  interface Props {
    class?: string;
    children?: Snippet;
  }

  let { class: className, children }: Props = $props();

  const current = use(Dropzone);
</script>

<div
  class={cn(className, dropzoneOverlayTheme({ visible: current.isDragOver }))}
  role="presentation"
  aria-hidden="true"
>
  {@render children?.()}
</div>
