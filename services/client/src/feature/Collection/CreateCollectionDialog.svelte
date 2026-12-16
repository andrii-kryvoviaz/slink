<script lang="ts">
  import { CreateCollectionForm } from '@slink/feature/Collection';
  import { Dialog } from '@slink/ui/components/dialog';

  import type { CollectionResponse } from '@slink/api/Response';

  import { Collections } from '@slink/lib/state/entity';
  import { use } from '@slink/lib/state/use';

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

  const collection = use(Collections);

  function close(item?: CollectionResponse) {
    if (!open) return;
    open = false;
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
    {open}
    initialData={{ name: initialName }}
    onSubmit={collection.create}
    onCreated={close}
    onCancel={() => close()}
  />
</Dialog>
