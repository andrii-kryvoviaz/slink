<script lang="ts">
  import { Popover as PopoverPrimitive } from 'bits-ui';
  import type { Snippet } from 'svelte';

  import { browser } from '$app/env';

  import { className } from '@slink/lib/utils/ui/className';

  import { media } from '@slink/utils/ui/media';
  import { Mounted } from '@slink/utils/ui/mounted.svelte';

  import PopoverContent from './popover-content.svelte';
  import PopoverTrigger from './popover-trigger.svelte';
  import {
    PopoverArrowTheme,
    PopoverContentTheme,
    PopoverTriggerTheme,
  } from './themes';

  type Props = {
    open?: boolean;
    trigger?: Snippet;
    triggerProps?: PopoverPrimitive.TriggerProps;
    contentProps?: PopoverPrimitive.ContentProps;
    withArrow?: boolean;
    responsive?: boolean;
    class?: string;
    contentClass?: string;
    triggerClass?: string;
    children?: Snippet<[{ close: () => void }]>;
    variant?: 'default' | 'glass' | 'floating' | 'minimal' | 'modern';
    triggerVariant?: 'default' | 'button' | 'ghost' | 'minimal';
    size?: 'none' | 'xs' | 'sm' | 'md' | 'lg' | 'xl' | 'auto';
    rounded?: 'none' | 'sm' | 'md' | 'lg' | 'xl' | '2xl' | 'full';
  };

  let {
    open = $bindable(false),
    trigger,
    children,
    triggerProps = {},
    contentProps = {},
    withArrow = false,
    responsive: enableResponsive = false,
    variant = 'default',
    triggerVariant = 'default',
    size = 'md',
    rounded = 'lg',
    class: customClass,
    contentClass,
    triggerClass,
    ...props
  }: Props = $props();

  const responsiveContentProps = $derived.by(
    (): PopoverPrimitive.ContentProps => {
      if (!enableResponsive) return contentProps;

      const mobile = browser && !media.sm;
      return {
        ...contentProps,
        side: mobile ? 'top' : (contentProps.side ?? 'bottom'),
        align: mobile ? 'center' : (contentProps.align ?? 'start'),
        sideOffset: mobile ? 12 : (contentProps.sideOffset ?? 8),
        alignOffset: mobile ? 0 : (contentProps.alignOffset ?? 0),
        avoidCollisions: true,
        collisionPadding: mobile ? 20 : (contentProps.collisionPadding ?? 16),
        sticky: 'partial',
      };
    },
  );

  const mounted = new Mounted();

  function close() {
    open = false;
  }

  let contentClasses = $derived(
    className(
      PopoverContentTheme({ variant, size, rounded }),
      contentClass,
      customClass,
    ),
  );

  let arrowClasses = $derived(className(PopoverArrowTheme({ variant })));

  let triggerClasses = $derived(
    className(PopoverTriggerTheme({ variant: triggerVariant }), triggerClass),
  );
</script>

{#if !mounted.current}
  {#if triggerProps.child}
    {@render triggerProps.child({ props: { class: triggerClasses } })}
  {:else}
    {@render trigger?.()}
  {/if}
{:else}
  <PopoverPrimitive.Root bind:open {...props}>
    <PopoverTrigger {...triggerProps} class={triggerClasses}>
      {@render trigger?.()}
    </PopoverTrigger>

    <PopoverContent
      side="bottom"
      align="start"
      sideOffset={8}
      {...responsiveContentProps}
      class={contentClasses}
    >
      {#if withArrow}
        <div class={arrowClasses}></div>
      {/if}
      {@render children?.({ close })}
    </PopoverContent>
  </PopoverPrimitive.Root>
{/if}
