<script lang="ts">
  import { CreateApiKeyForm, CreatedKeyDisplay } from '@slink/feature/User';
  import { Dialog } from '@slink/ui/components/dialog';

  import { use } from '@slink/lib/state';
  import { Creation, Input } from '@slink/lib/state/ApiKeyStore.svelte';

  let { open, dismiss }: { open: () => boolean; dismiss: () => void } =
    $props();

  use.provide(Input, {
    get open() {
      return open();
    },
    dismiss: () => dismiss(),
  });
  const state = use(Creation);
</script>

<Dialog
  bind:open={
    open,
    (value) => {
      if (!value) state.dismiss();
    }
  }
  size="md"
  variant={state.created ? 'green' : 'purple'}
>
  {#snippet children()}
    {#if state.created}
      <CreatedKeyDisplay
        createdKey={state.created}
        isDownloadingConfig={state.download.pending}
        onDownloadConfig={state.save}
        onClose={state.dismiss}
      />
    {:else}
      <CreateApiKeyForm
        bind:formData={state.draft}
        isCreating={state.create.pending}
        errors={state.errors}
        onSubmit={state.submit}
        onCancel={state.dismiss}
      />
    {/if}
  {/snippet}
</Dialog>
