<script lang="ts">
  import { Plain, type PlainProps } from '@slink/ui/components/button';

  import { cn } from '@slink/utils/ui';

  import {
    type ButtonGroupItemVariant,
    type ButtonGroupSize,
    buttonGroupItemVariants,
  } from './button-group.svelte';

  type Props = PlainProps & {
    variant?: ButtonGroupItemVariant;
    size?: ButtonGroupSize;
    active?: boolean;
    disableTooltip?: boolean;
  };

  let {
    class: customClass,
    variant = 'default',
    size = 'md',
    active = false,
    disableTooltip,
    tooltipProps,
    ref = $bindable(null),
    ...restProps
  }: Props = $props();

  const classes = $derived(
    cn(buttonGroupItemVariants({ variant, size, active }), customClass),
  );
  const look = $derived({
    side: 'bottom' as const,
    sideOffset: 8,
    disabled: disableTooltip,
    ...tooltipProps,
  });
</script>

<Plain bind:ref {...restProps} class={classes} tooltipProps={look} />
