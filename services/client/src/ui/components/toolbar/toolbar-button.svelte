<script lang="ts">
  import { Hint, type Hinted } from '@slink/ui/components/tooltip';
  import { Toolbar as Primitive, mergeProps } from 'bits-ui';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Toolbar } from './context';
  import {
    type ToolbarButtonShape,
    toolbarButtonVariants,
  } from './toolbar.theme';

  type Link = Omit<Primitive.LinkProps, 'child' | 'ref'> & { href: string };
  type Button = Primitive.ButtonProps & { href?: never };
  type Props = (Link | Button) &
    Hinted & {
      shape?: ToolbarButtonShape;
      active?: boolean;
      loading?: boolean;
    };

  let {
    shape,
    active = false,
    loading = false,
    tooltip,
    tooltipProps,
    class: className,
    children: content,
    ...restProps
  }: Props = $props();

  const toolbar = use(Toolbar);

  const style = $derived({
    class: cn(
      toolbarButtonVariants({
        shape: shape ?? toolbar.shape,
        surface: toolbar.surface,
        tone: toolbar.tone,
        active,
        loading,
      }),
      className,
    ),
    'data-active': active ? '' : undefined,
    'data-loading': loading ? '' : undefined,
  });
</script>

<Hint text={tooltip} look={tooltipProps} id={restProps.id}>
  {#snippet children(props)}
    {#if restProps.href !== undefined}
      {const link = $derived({ ...mergeProps(props, restProps), ...style })}
      {#if toolbar.withinRoot}
        <Primitive.Link {...link} type={undefined} children={content} />
      {:else}
        <a {...link} type={undefined}>
          {@render content?.()}
        </a>
      {/if}
    {:else}
      {const { child, ...button } = $derived(restProps)}
      {const attributes = $derived({
        ...mergeProps(props, button),
        ...style,
      })}
      {#if toolbar.withinRoot}
        <Primitive.Button {...attributes} {child} children={content} />
      {:else if child}
        {@render child({ props: attributes })}
      {:else}
        <button type="button" {...attributes}>
          {@render content?.()}
        </button>
      {/if}
    {/if}
  {/snippet}
</Hint>
