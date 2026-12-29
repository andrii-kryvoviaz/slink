<script lang="ts">
  import { BatchActionConfirmation } from '@slink/feature/Image';
  import { Batch } from '@slink/feature/Image/History/Batch.svelte';
  import { Button } from '@slink/ui/components/button';
  import { Overlay } from '@slink/ui/components/popover';

  import Icon from '@iconify/svelte';

  import { features } from '@slink/lib/settings';
  import { use } from '@slink/lib/state';

  const batch = use(Batch);
</script>

<Overlay
  variant="floating"
  rounded="xl"
  contentProps={{ align: 'center', side: 'top', sideOffset: 8 }}
>
  {#snippet trigger()}
    <Button
      variant="ghost"
      size="sm"
      rounded="full"
      class="gap-1.5"
      disabled={batch.pending}
    >
      <Icon icon="lucide:eye" class="w-4 h-4" />
      <span class="hidden sm:inline">Visibility</span>
    </Button>
  {/snippet}
  {#snippet children({ close })}
    <BatchActionConfirmation
      count={batch.selectedItemCount}
      icon="lucide:eye"
      loading={batch.pending}
      onCancel={close}
    >
      {#snippet title()}Change Visibility{/snippet}
      {#snippet description()}Set visibility for selected images{/snippet}
      {#snippet actions()}
        <Button
          variant="glass"
          rounded="full"
          size="sm"
          onclick={() => batch.visibility(true)}
          class="flex-1 gap-1.5"
          disabled={batch.pending}
        >
          <Icon icon="lucide:eye" class="w-4 h-4" />
          Make Public
        </Button>
        {#if !features.publicOnly}
          <Button
            variant="glass"
            rounded="full"
            size="sm"
            onclick={() => batch.visibility(false)}
            class="flex-1 gap-1.5"
            disabled={batch.pending}
          >
            <Icon icon="lucide:eye-off" class="w-4 h-4" />
            Make Private
          </Button>
        {/if}
      {/snippet}
    </BatchActionConfirmation>
  {/snippet}
</Overlay>
