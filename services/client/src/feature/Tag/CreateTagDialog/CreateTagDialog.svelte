<script lang="ts">
  import { CreateTagForm } from '@slink/feature/Tag';
  import { Dialog } from '@slink/ui/components/dialog';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { use } from '@slink/lib/state';
  import { Tags } from '@slink/lib/state/entity';

  interface Props {
    open: boolean;
    initialName?: string;
    onCreated: (item: Tag) => void;
    onClose?: () => void;
  }

  let {
    open = $bindable(),
    initialName = '',
    onCreated,
    onClose,
  }: Props = $props();

  const tag = use(Tags);

  function close(item?: Tag) {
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
      <CreateTagForm
        initialData={{ name: initialName }}
        onSubmit={tag.create}
        onCreated={close}
        onCancel={() => close()}
      />
    {/key}
  {/if}
</Dialog>
