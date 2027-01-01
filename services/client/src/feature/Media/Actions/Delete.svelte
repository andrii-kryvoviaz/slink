<script lang="ts">
  import * as Control from '@slink/ui/components/control';

  import { use } from '@slink/lib/state';

  import { State } from './State.svelte';

  const actions = use(State);
</script>

<Control.Item
  label="Delete media"
  panel="delete"
  tone="danger"
  disabled={actions.removal.pending}
>
  <Control.Icon name="lucide:trash-2" />
</Control.Item>
