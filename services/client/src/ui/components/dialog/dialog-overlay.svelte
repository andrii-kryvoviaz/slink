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

  const modal = use(Modal);
  const backdrop = $derived(backdropProp ?? modal.backdrop);
  const animation = $derived(animationProp ?? modal.animation);
</script>

<DialogPrimitive.Overlay
  bind:ref
  data-slot="dialog-overlay"
  class={cn(modalOverlayVariants({ backdrop, animation }), className)}
  {...restProps}
/>
