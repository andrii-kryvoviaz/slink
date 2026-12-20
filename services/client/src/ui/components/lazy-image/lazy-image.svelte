<script lang="ts">
  import type { Snippet } from 'svelte';
  import { tv } from 'tailwind-variants';

  import type { HTMLImgAttributes } from 'svelte/elements';

  import { cn } from '@slink/utils/ui/index.js';

  import { status } from './status';

  const imageVariants = tv({
    base: 'transition-opacity duration-300',
    variants: {
      status: {
        loading: 'opacity-0',
        loaded: 'opacity-100',
        error: 'opacity-0',
      },
    },
  });

  interface Props extends Omit<HTMLImgAttributes, 'placeholder'> {
    ref?: HTMLImageElement | null;
    placeholder?: Snippet;
    containerClass?: string;
  }

  let {
    ref = $bindable(null),
    src,
    alt,
    placeholder,
    class: className,
    containerClass,
    ...restProps
  }: Props = $props();

  let phase: ReturnType<typeof status> = $derived(status(ref, src));
</script>

<div class={cn('relative', containerClass)}>
  {#if phase === 'loading' || phase === 'error'}
    <div class="absolute inset-0 flex items-center justify-center">
      {#if placeholder}
        {@render placeholder()}
      {/if}
    </div>
  {/if}
  {#if src}
    <img
      bind:this={ref}
      {src}
      {alt}
      class={imageVariants({
        status: phase ?? 'loaded',
        class: className as string,
      })}
      {...restProps}
      onload={(event) => {
        phase = 'loaded';
        restProps.onload?.(event);
      }}
      onerror={(event) => {
        phase = 'error';
        restProps.onerror?.(event);
      }}
    />
  {/if}
</div>
