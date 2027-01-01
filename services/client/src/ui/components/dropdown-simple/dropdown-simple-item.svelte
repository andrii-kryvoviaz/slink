<script lang="ts">
  import { Loader } from '@slink/feature/Layout';
  import { DropdownMenu } from 'bits-ui';
  import type { Snippet } from 'svelte';

  import type { HTMLAnchorAttributes } from 'svelte/elements';

  import {
    type DropdownSimpleItemVariant,
    dropdownSimpleItemIconTheme,
    dropdownSimpleItemTextTheme,
    dropdownSimpleItemTheme,
  } from './dropdown-simple-item.theme';

  type Props = DropdownMenu.ItemProps & {
    href?: HTMLAnchorAttributes['href'];
    download?: HTMLAnchorAttributes['download'];
    variant?: DropdownSimpleItemVariant;
    danger?: boolean;
    disabled?: boolean;
    loading?: boolean;
    icon?: Snippet;
    children?: Snippet;
    on?: {
      click: (event: Event) => void;
    };
  };

  let {
    variant = 'default',
    danger = false,
    disabled = false,
    loading = false,
    href,
    download,
    icon,
    children,
    on,
    ...props
  }: Props = $props();

  function handleClick(event: Event) {
    if (disabled) {
      return;
    }

    on?.click(event);
  }
</script>

{#snippet row()}
  <span
    class={dropdownSimpleItemTheme({
      variant,
      danger,
      disabled,
      state: loading ? 'loading' : 'normal',
    })}
  >
    <div class={dropdownSimpleItemIconTheme()}>
      {#if loading}
        <Loader variant="minimal" size="xs" />
      {:else}
        {@render icon?.()}
      {/if}
    </div>
    <span class={dropdownSimpleItemTextTheme()}>
      {@render children?.()}
    </span>
  </span>
{/snippet}

{#if href}
  <DropdownMenu.Item {...props} onSelect={handleClick}>
    {#snippet child({ props })}
      <a {...props} {href} {download} class={['block', props.class]}>
        {@render row()}
      </a>
    {/snippet}
  </DropdownMenu.Item>
{:else}
  <DropdownMenu.Item {...props} onSelect={handleClick}>
    {@render row()}
  </DropdownMenu.Item>
{/if}
