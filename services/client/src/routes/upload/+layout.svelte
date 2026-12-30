<script lang="ts">
  import { page } from '$app/state';

  import { account } from '@slink/lib/auth/account.svelte';
  import { features } from '@slink/lib/settings';
  import { StateProvider } from '@slink/lib/state';
  import { Uploader } from '@slink/lib/state/upload/Uploader.svelte';

  import type { LayoutProps } from './$types';

  let props: LayoutProps = $props();

  const identity = $derived(
    props.data.target.kind === 'none'
      ? (page.state.upload ?? null)
      : props.data.target.id,
  );
</script>

{#key identity}
  <StateProvider
    slices={{ Uploader }}
    input={{
      Uploader: {
        get target() {
          return props.data.target;
        },
        get authenticated() {
          return account.signed;
        },
        get guests() {
          return features.guestUploads;
        },
        get public() {
          return features.anonymous;
        },
        get formats() {
          return features.formats;
        },
      },
    }}
  >
    {@render props.children()}
  </StateProvider>
{/key}
