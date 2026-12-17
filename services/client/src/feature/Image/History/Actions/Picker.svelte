<script lang="ts" generics="T extends { id: string }">
  import { Batch, BatchActionConfirmation } from '@slink/feature/Image';
  import { Button } from '@slink/ui/components/button';
  import type { Anchor, Control } from '@slink/ui/components/picker';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';
  import type { Draft, Selection } from '@slink/lib/state/selection';

  interface Props {
    draft: Draft<T>;
    icon: string;
    label: string;
    title: string;
    child: Snippet<[Control & { selection: Selection<T> }]>;
  }

  let { draft, icon, label, title: heading, child }: Props = $props();

  const placement: Readonly<NonNullable<Control['contentProps']>> = {
    align: 'center',
    side: 'top',
    sideOffset: 8,
  };

  const batch = use(Batch);
  const disabled = $derived(!draft.dirty || batch.pending);
  let failed = $state(false);

  function reset() {
    failed = false;
    draft.reset();
  }

  async function apply(close: () => void) {
    if (disabled) return;
    failed = false;
    try {
      await draft.apply();
      close();
    } catch {
      failed = true;
    }
  }
</script>

{#snippet trigger({ props }: Anchor)}
  <Button
    {...props}
    variant="ghost"
    size="sm"
    rounded="full"
    class="gap-1.5"
    disabled={batch.pending}
  >
    <Icon {icon} class="w-4 h-4" />
    <span class="hidden sm:inline">{label}</span>
  </Button>
{/snippet}

{#snippet panel(list: Snippet, close: () => void)}
  <BatchActionConfirmation
    count={batch.selectedItemCount}
    {icon}
    loading={batch.pending}
    onCancel={close}
  >
    {#snippet title()}{heading}{/snippet}
    {#snippet description()}Select items to apply{/snippet}
    <div class="[&>*]:w-full">{@render list()}</div>
    {#if failed}<p role="alert" class="text-danger text-sm">
        Unable to apply changes. Please try again.
      </p>{/if}
    {#snippet actions()}
      <Button
        variant="glass"
        rounded="full"
        size="sm"
        onclick={close}
        class="flex-1"
        disabled={batch.pending}
      >
        Cancel
      </Button>
      <Button
        variant="default"
        rounded="full"
        size="sm"
        onclick={() => apply(close)}
        class="flex-1 gap-1.5 font-medium shadow-lg hover:shadow-xl transition-all duration-200"
        {disabled}
      >
        <Icon icon="lucide:check" class="h-4 w-4" />
        Apply
      </Button>
    {/snippet}
  </BatchActionConfirmation>
{/snippet}

{@render child({
  selection: draft,
  disabled: batch.pending,
  onOpen: reset,
  trigger,
  panel,
  contentProps: placement,
})}
