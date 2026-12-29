<script lang="ts">
  import { CreateCollectionForm } from '@slink/feature/Collection';
  import { Dialog } from '@slink/ui/components/dialog';

  import type { CollectionItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';
  import { Collections } from '@slink/lib/state/entity';

  interface Props {
    open: boolean;
    initialName?: string;
    onCreated: (item: CollectionItem) => void;
    onClose?: () => void;
  }

  let {
    open = $bindable(),
    initialName = '',
    onCreated,
    onClose,
  }: Props = $props();

  const collection = use(Collections);

  function close(item?: CollectionItem) {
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
  {#if open}
    {#key initialName}
      <CreateCollectionForm
        initialData={{ name: initialName }}
        onSubmit={collection.create}
        onCreated={close}
        onCancel={() => close()}
      />
    {/key}
  {/if}
</Dialog>
