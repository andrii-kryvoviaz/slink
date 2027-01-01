<script lang="ts">
  import { Plain } from '@slink/ui/components/button';
  import type { VariantProps } from 'class-variance-authority';

  import Icon from '@iconify/svelte';

  import {
    passwordToggleIconVariants,
    passwordToggleVariants,
  } from './PasswordToggle.theme';

  type IconSize = VariantProps<typeof passwordToggleIconVariants>['size'];

  interface Props {
    visible: boolean;
    onclick: () => void;
    size?: IconSize;
    inline?: boolean;
    class?: string;
  }

  let {
    visible,
    onclick,
    size = 'md',
    inline = false,
    class: className,
  }: Props = $props();

  const label = $derived.by(() => {
    if (visible) return 'Hide password';
    return 'Show password';
  });
</script>

{#snippet toggle()}
  <Plain
    {onclick}
    tooltip={label}
    tooltipProps={{ size: 'xs', sideOffset: 8 }}
    class="{passwordToggleVariants({ inline })} {className}"
  >
    {#if visible}
      <Icon icon="ph:eye-slash" class={passwordToggleIconVariants({ size })} />
    {:else}
      <Icon icon="ph:eye" class={passwordToggleIconVariants({ size })} />
    {/if}
  </Plain>
{/snippet}

{#if inline}
  {@render toggle()}
{:else}
  <div class="absolute inset-y-0 right-0 flex items-center">
    {@render toggle()}
  </div>
{/if}
