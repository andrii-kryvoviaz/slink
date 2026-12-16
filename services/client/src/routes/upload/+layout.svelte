<script lang="ts">
  import { page } from '$app/state';

  import { StateProvider, provide } from '@slink/lib/state';
  import { Input, Uploader } from '@slink/lib/state/upload/Uploader.svelte';

  import type { LayoutProps } from './$types';

  let props: LayoutProps = $props();

  provide(Input, {
    get target() {
      return props.data.target;
    },
    get authenticated() {
      return !!props.data.user;
    },
    get guests() {
      return !!props.data.globalSettings?.access?.allowGuestUploads;
    },
    get public() {
      return !!props.data.globalSettings?.access?.allowUnauthenticatedAccess;
    },
  });

  const identity = $derived(
    props.data.target.kind === 'none'
      ? (page.state.upload ?? null)
      : props.data.target.id,
  );
</script>

{#key identity}
  <StateProvider slices={{ Uploader }}>
    {@render props.children()}
  </StateProvider>
{/key}
