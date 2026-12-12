<script lang="ts">
  import { CreateTagForm } from '@slink/feature/Tag';
  import { Dialog } from '@slink/ui/components/dialog';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { createTag } from '@slink/lib/state/PickerCatalog.svelte';
  import { Submission } from '@slink/lib/state/core/Submission.svelte';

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

  const form = new Submission();

  function close(item?: Tag) {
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
  <CreateTagForm
    isCreating={form.pending}
    initialData={{ name: initialName }}
    errors={form.errors}
    onSubmit={(data) =>
      form.run(() => createTag(data.name, data.parentId), close)}
    onCancel={() => close()}
  />
</Dialog>
