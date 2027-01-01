<script lang="ts">
  import { TagPicker } from '@slink/feature/Tag';

  import { use } from '@slink/lib/state';

  import { Batch } from './Batch.svelte';
  import Picker from './Picker.svelte';

  const { changes } = use(Batch);
</script>

<Picker draft={changes.tags} icon="lucide:tag" label="Tag" title="Assign Tags">
  {#snippet child(props)}
    <TagPicker {...props} />
  {/snippet}
</Picker>
