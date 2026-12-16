<script lang="ts">
  import {
    actionButtonVariants,
    iconSizeVariants,
  } from '@slink/feature/Image/Actions/actions.theme';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import { ButtonGroupItem, DropdownSimpleItem } from '@slink/ui/components';
  import { Overlay } from '@slink/ui/components/popover';
  import type { ComponentProps, Snippet } from 'svelte';

  import Icon from '@iconify/svelte';
  import type { HTMLButtonAttributes } from 'svelte/elements';

  import { use } from '@slink/lib/state';

  interface Props {
    display?: 'button' | 'item';
    icon: string;
    label: string;
    overlayKey: 'collection' | 'tag' | 'delete';
    variant?: 'default' | 'destructive';
    disabled?: boolean;
    size?: ComponentProps<typeof Overlay>['size'];
    children: Snippet;
  }

  let {
    display = 'button',
    icon: iconName,
    label,
    overlayKey,
    variant = 'default',
    disabled = false,
    size,
    children,
  }: Props = $props();

  const context = use(Actions);
  const { actions } = context;

  const openFromMenu = () => {
    actions.overlays[overlayKey] = true;
  };
</script>

{#if display === 'item'}
  <DropdownSimpleItem
    danger={variant === 'destructive'}
    on={{ click: openFromMenu }}
  >
    {#snippet icon()}
      <Icon icon={iconName} class="h-4 w-4" />
    {/snippet}
    <span>{label}</span>
  </DropdownSimpleItem>
{:else}
  {#snippet trigger({ props }: { props: HTMLButtonAttributes })}
    <ButtonGroupItem
      {...props}
      {variant}
      class={actionButtonVariants({ layout: context.layout, variant })}
      aria-label={label}
      tooltip={label}
      disableTooltip={actions.overlays[overlayKey]}
    >
      <Icon
        icon={iconName}
        class={iconSizeVariants({ layout: context.layout })}
      />
    </ButtonGroupItem>
  {/snippet}
  <Overlay
    bind:open={actions.overlays[overlayKey]}
    variant="floating"
    {size}
    triggerProps={{ child: trigger, disabled }}
    contentProps={context.overlayContentProps}
  >
    {@render children()}
  </Overlay>
{/if}
