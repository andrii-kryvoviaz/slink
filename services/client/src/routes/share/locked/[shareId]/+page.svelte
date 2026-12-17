<script lang="ts">
  import * as Share from '@slink/feature/Share';

  import { StateProvider } from '@slink/lib/state';

  import type { PageData } from './$types';

  interface Props {
    data: PageData;
  }

  let { data }: Props = $props();
</script>

{#key data.shareId}
  <StateProvider slices={{ Unlock: Share.Unlock }}>
    <Share.PasswordPrompt shareId={data.shareId} />
  </StateProvider>
{/key}
