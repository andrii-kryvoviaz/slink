<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';

  import { use } from '@slink/lib/state';

  import { Batch } from './Batch.svelte';
  import Picker from './Picker.svelte';

  const { changes } = use(Batch);
</script>

<Picker
  draft={changes.collections}
  icon="lucide:folder"
  label="Collection"
  title="Add to Collection"
>
  {#snippet child(props)}
    <CollectionPicker {...props} />
  {/snippet}
</Picker>
