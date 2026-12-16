<script lang="ts">
  import * as Dialog from '@slink/ui/components/dialog';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Modal } from './modal-context.js';
  import {
    type ModalVariant,
    modalHeaderIconContainerVariants,
    modalHeaderIconVariants,
  } from './modal.theme.js';

  type Props = {
    variant?: ModalVariant;
    icon: Snippet;
    title: Snippet;
    description?: Snippet;
  };

  let { variant: variantProp, icon, title, description }: Props = $props();

  const context = use(Modal, { optional: true });
  const variant = $derived(variantProp ?? context?.variant ?? 'blue');
</script>

<Dialog.Header
  class="flex flex-row items-start gap-4 pb-4 border-b border-foreground/[0.04] dark:border-foreground/[0.06]"
>
  <div class={modalHeaderIconContainerVariants({ variant })}>
    <span class={modalHeaderIconVariants({ variant })}>
      {@render icon()}
    </span>
  </div>
  <div class="flex-1 min-w-0">
    <Dialog.Title
      class="text-lg font-semibold text-foreground dark:text-foreground/95 tracking-tight"
    >
      {@render title()}
    </Dialog.Title>
    {#if description}
      <Dialog.Description
        class="text-sm text-foreground-muted dark:text-foreground-muted/80 mt-1"
      >
        {@render description()}
      </Dialog.Description>
    {/if}
  </div>
</Dialog.Header>
