<script lang="ts">
  import { Dialog as DialogPrimitive } from 'bits-ui';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Modal } from './modal-context.js';
  import {
    type ModalAnimation,
    type ModalBackdrop,
    modalOverlayVariants,
  } from './modal.theme.js';

  let {
    ref = $bindable(null),
    class: className,
    backdrop: backdropProp,
    animation: animationProp,
    ...restProps
  }: DialogPrimitive.OverlayProps & {
    backdrop?: ModalBackdrop;
    animation?: ModalAnimation;
  } = $props();

  const context = use(Modal, { optional: true });
  const backdrop = $derived(backdropProp ?? context?.backdrop ?? 'enabled');
  const animation = $derived(animationProp ?? context?.animation ?? 'fade');
</script>

<DialogPrimitive.Overlay
  bind:ref
  data-slot="dialog-overlay"
  class={cn(modalOverlayVariants({ backdrop, animation }), className)}
  {...restProps}
/>
