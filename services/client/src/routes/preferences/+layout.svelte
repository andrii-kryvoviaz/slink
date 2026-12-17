<script lang="ts">
  import { StateProvider } from '@slink/lib/state';

  import type { LayoutProps } from './$types';
  import { Editor } from './Editor.svelte';

  let { children }: LayoutProps = $props();
</script>

<StateProvider slices={{ Editor }}>
  {@render children()}
</StateProvider>
