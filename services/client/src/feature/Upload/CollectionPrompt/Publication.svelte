<script lang="ts">
  import { Share } from '@slink/feature/Share/State/State.svelte';

  import { use } from '@slink/lib/state';
  import { Shares } from '@slink/lib/state/shares.svelte';

  import CollectionPrompt from './CollectionPrompt.svelte';

  let {
    count,
    created,
    pending,
    onView,
  }: {
    count: number;
    created: { id: string; name: string };
    pending: boolean;
    onView: () => void;
  } = $props();

  const shares = use(Shares);
  const share = use(Share, {
    fetchShare: () => shares.issue({ type: 'collections', id: created.id }),
  });
</script>

<CollectionPrompt {count} {created} {pending} {onView} {share} />
