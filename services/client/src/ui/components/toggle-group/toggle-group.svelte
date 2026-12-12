<script lang="ts" generics="T extends string | number = string">
  import { RadioGroup } from 'bits-ui';

  import Icon from '@iconify/svelte';

  import { className } from '@slink/utils/ui/className';

  import {
    toggleGroupIconTheme,
    toggleGroupInnerTheme,
    toggleGroupItemTheme,
    toggleGroupTheme,
  } from './toggle-group.theme';
  import type { ToggleGroupProps } from './toggle-group.types';

  let {
    value,
    options,
    onValueChange,
    size = 'md',
    rounded = 'lg',
    variant = 'muted',
    fill = false,
    orientation = 'horizontal',
    className: customClassName = '',
    'aria-label': ariaLabel,
    disabled = false,
  }: ToggleGroupProps<T> = $props();

  const selected = $derived(
    options.findIndex((option) => option.value === value),
  );

  type Radius = NonNullable<ToggleGroupProps['rounded']>;
  const radius = {
    none: 'none',
    sm: 'none',
    md: 'sm',
    lg: 'md',
    xl: 'lg',
    full: 'full',
  } as const satisfies Record<Radius, Radius>;

  const select = (index: string) => {
    const option = options[Number(index)];
    if (disabled || !option || option.disabled || option.value === value)
      return;
    onValueChange(option.value);
  };
</script>

<RadioGroup.Root
  bind:value={() => String(selected), select}
  {disabled}
  {orientation}
  class={className(
    toggleGroupTheme({ size, orientation, rounded }),
    customClassName,
  )}
  aria-label={ariaLabel}
  aria-orientation={orientation}
>
  <div
    class={toggleGroupInnerTheme({
      fill,
      orientation,
      rounded: radius[rounded],
    })}
  >
    {#each options as option, index (option.value)}
      <RadioGroup.Item
        value={String(index)}
        aria-label={option.label
          ? `Select ${option.label}`
          : `Select ${option.value}`}
        disabled={option.disabled}
        class={toggleGroupItemTheme({
          size,
          variant,
          fill,
          rounded: radius[rounded],
        })}
      >
        {#if option.icon}
          <Icon
            icon={option.icon}
            class={toggleGroupIconTheme({
              size,
              hasLabel: !!option.label,
            })}
          />
        {/if}
        {#if option.label}
          <span>{option.label}</span>
        {/if}
      </RadioGroup.Item>
    {/each}
  </div>
</RadioGroup.Root>
