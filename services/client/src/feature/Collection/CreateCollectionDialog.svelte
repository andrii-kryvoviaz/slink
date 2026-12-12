<script lang="ts">
  import { CreateCollectionForm } from '@slink/feature/Collection';
  import { Dialog } from '@slink/ui/components/dialog';

  import type { CollectionResponse } from '@slink/api/Response';

  import { createCollection } from '@slink/lib/state/PickerCatalog.svelte';
  import { Submission } from '@slink/lib/state/core/Submission.svelte';

  interface Props {
    open: boolean;
    initialName?: string;
    onCreated: (item: CollectionResponse) => void;
    onClose?: () => void;
  }

  let {
    open = $bindable(),
    initialName = '',
    onCreated,
    onClose,
  }: Props = $props();

  const form = new Submission();

  function close(item?: CollectionResponse) {
    if (!open) return;
    open = false;
    form.reset();
    if (item) onCreated(item);
    onClose?.();
  }
</script>

<Dialog
  {open}
  onOpenChange={(value) => {
    if (!value) close();
  }}
>
  <CreateCollectionForm
    isSubmitting={form.pending}
    initialData={{ name: initialName }}
    errors={form.errors}
    onSubmit={(data) => form.run(() => createCollection(data), close)}
    onCancel={() => close()}
  />
</Dialog>
