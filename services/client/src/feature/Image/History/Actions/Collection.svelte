<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';
  import { Batch } from '@slink/feature/Image';

  import { use } from '@slink/lib/state';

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
