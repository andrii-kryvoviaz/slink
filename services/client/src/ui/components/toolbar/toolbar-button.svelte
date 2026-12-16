<script lang="ts">
  import { Toolbar as Primitive } from 'bits-ui';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Toolbar } from './context';
  import {
    type ToolbarButtonShape,
    toolbarButtonVariants,
  } from './toolbar.theme';

  type Link = Omit<Primitive.LinkProps, 'child' | 'ref'> & { href: string };
  type Button = Primitive.ButtonProps & { href?: never };
  type Props = (Link | Button) & {
    shape?: ToolbarButtonShape;
    active?: boolean;
    loading?: boolean;
  };

  let {
    shape,
    active = false,
    loading = false,
    class: className,
    children,
    ...restProps
  }: Props = $props();

  const context = use(Toolbar, { optional: true });
  const fallbackShape: ToolbarButtonShape = context ? 'segment' : 'pill';

  const style = $derived({
    class: cn(
      toolbarButtonVariants({
        shape: shape ?? fallbackShape,
        surface: context?.surface ?? 'floating',
        tone: context?.tone ?? 'dark',
        active,
        loading,
      }),
      className,
    ),
    'data-active': active ? '' : undefined,
    'data-loading': loading ? '' : undefined,
  });
</script>

{#if restProps.href !== undefined}
  {#if context?.withinRoot}
    <Primitive.Link {...restProps} {...style} type={undefined} {children} />
  {:else}
    <a {...restProps} {...style} type={undefined}>
      {@render children?.()}
    </a>
  {/if}
{:else}
  {@const { child, ...button } = restProps}
  {@const props = { ...button, ...style }}
  {#if context?.withinRoot}
    <Primitive.Button {...props} {child} {children} />
  {:else if child}
    {@render child({ props })}
  {:else}
    <button type="button" {...props}>
      {@render children?.()}
    </button>
  {/if}
{/if}
