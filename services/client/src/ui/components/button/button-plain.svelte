<script lang="ts" module>
  import type { Hinted } from '@slink/ui/components/tooltip';
  import { Button as Primitive } from 'bits-ui';

  export type PlainProps = Primitive.RootProps & Hinted;
</script>

<script lang="ts">
  import { Hint } from '@slink/ui/components/tooltip';
  import { mergeProps } from 'bits-ui';

  let {
    tooltip,
    tooltipProps,
    ref = $bindable(null),
    disabled,
    children: content,
    ...restProps
  }: PlainProps = $props();
</script>

<Hint text={tooltip} look={tooltipProps} id={restProps.id}>
  {#snippet children(props)}
    <Primitive.Root
      bind:ref
      type="button"
      {...mergeProps(props, restProps)}
      {disabled}
    >
      {@render content?.()}
    </Primitive.Root>
  {/snippet}
</Hint>
