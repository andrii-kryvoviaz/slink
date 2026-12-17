<script lang="ts">
  import { Batch } from '@slink/feature/Image';
  import { TagPicker } from '@slink/feature/Tag';

  import { use } from '@slink/lib/state';

  import Picker from './Picker.svelte';

  const { changes } = use(Batch);
</script>

<Picker draft={changes.tags} icon="lucide:tag" label="Tag" title="Assign Tags">
  {#snippet child(props)}
    <TagPicker {...props} />
  {/snippet}
</Picker>
