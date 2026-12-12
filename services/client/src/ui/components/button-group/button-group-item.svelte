<script lang="ts">
  import { Tooltip } from '@slink/ui/components/tooltip';
  import { Button as Primitive, mergeProps } from 'bits-ui';

  import { cn } from '@slink/utils/ui';

  import {
    type ButtonGroupItemVariant,
    type ButtonGroupSize,
    buttonGroupItemVariants,
  } from './button-group.svelte';

  type Props = Primitive.RootProps & {
    variant?: ButtonGroupItemVariant;
    size?: ButtonGroupSize;
    active?: boolean;
    tooltip?: string;
    disableTooltip?: boolean;
  };

  let {
    class: customClass,
    variant = 'default',
    size = 'md',
    active = false,
    disabled,
    tooltip,
    disableTooltip,
    ref = $bindable(null),
    children,
    ...restProps
  }: Props = $props();

  const classes = $derived(
    cn(buttonGroupItemVariants({ variant, size, active }), customClass),
  );
</script>

{#snippet item(props: Record<string, unknown>)}
  <Primitive.Root
    bind:ref
    type="button"
    {...mergeProps(props, restProps)}
    class={classes}
    {disabled}
  >
    {@render children?.()}
  </Primitive.Root>
{/snippet}

{#if tooltip}
  <Tooltip
    side="bottom"
    sideOffset={8}
    withArrow={false}
    triggerProps={{ id: restProps.id, disabled: disableTooltip }}
  >
    {#snippet triggerChild({ props })}
      {@render item(props)}
    {/snippet}
    {tooltip}
  </Tooltip>
{:else}
  {@render item({})}
{/if}
