<script lang="ts">
  import { Command as CommandPrimitive } from 'bits-ui';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Container, Search } from './context.svelte';
  import {
    filterClearButtonVariants,
    filterFieldVariants,
    filterLeadingIconVariants,
  } from './filter.theme';

  interface Props {
    placeholder?: string;
    hideIcon?: boolean;
    leadingIcon?: string;
    value?: string;
    onValueChange?: (value: string) => void;
    onClear?: () => void;
    class?: string;
    inputClass?: string;
  }

  let {
    placeholder = 'Search...',
    hideIcon = false,
    leadingIcon = 'ph:magnifying-glass',
    value = $bindable(),
    onValueChange,
    onClear,
    class: className,
    inputClass,
  }: Props = $props();

  const scope = use(Container);
  const current = use(Search, { optional: true });

  let inputEl = $state<HTMLInputElement | null>(null);

  $effect(() => {
    if (current) {
      current.registerInput(inputEl ?? undefined);
      return () => current.registerInput(undefined);
    }
  });

  const currentValue = $derived(current ? current.searchTerm : (value ?? ''));
  const disabled = $derived(scope.disabled());

  const handleFocus = () => {
    if (current?.autocomplete && !disabled) {
      current.open = true;
    }
  };

  const handleKeydown = (e: KeyboardEvent) => {
    if (disabled) return;
    current?.handleKeydown(e);
  };

  const applyValue = (next: string) => {
    if (current) {
      current.searchTerm = next;
    } else {
      value = next;
      onValueChange?.(next);
    }
  };

  const handleClear = () => {
    if (current) {
      current.clear();
    } else {
      value = '';
      onValueChange?.('');
    }
    onClear?.();
  };

  const inputClassName = $derived(
    cn(
      filterFieldVariants({ variant: scope.variant, size: scope.size }),
      inputClass,
    ),
  );
</script>

<div class={cn('flex items-center gap-2 flex-1 min-w-0', className)}>
  {#if !hideIcon}
    <Icon
      icon={leadingIcon}
      class={filterLeadingIconVariants({
        variant: scope.variant,
        size: scope.size,
      })}
    />
  {/if}

  {#if current?.autocomplete}
    <CommandPrimitive.Input
      bind:ref={inputEl}
      bind:value={() => currentValue, applyValue}
      onkeydown={handleKeydown}
      onfocus={handleFocus}
      {placeholder}
      {disabled}
      class={inputClassName}
      autocomplete="off"
      spellcheck="false"
    />
  {:else}
    <input
      bind:this={inputEl}
      bind:value={() => currentValue, applyValue}
      onkeydown={handleKeydown}
      onfocus={handleFocus}
      {placeholder}
      {disabled}
      class={inputClassName}
      type="text"
      autocomplete="off"
      spellcheck="false"
    />
  {/if}

  {#if currentValue.trim() && !disabled}
    <button
      type="button"
      onclick={handleClear}
      aria-label="Clear"
      class={filterClearButtonVariants({
        variant: scope.variant,
        size: scope.size,
      })}
    >
      <Icon icon="ph:x" class="w-3 h-3" />
    </button>
  {/if}
</div>
