<script lang="ts">
  import { Button } from '@slink/ui/components/button';
  import { tv } from 'tailwind-variants';

  import Icon from '@iconify/svelte';

  interface Props {
    onPrev: () => void;
    onNext: () => void;
    hasPrev: boolean;
    hasNext: boolean;
    retry?: () => void;
    class?: string;
  }

  let {
    onPrev,
    onNext,
    hasPrev,
    hasNext,
    retry,
    class: className,
  }: Props = $props();

  const controls = tv({
    base: 'flex-col gap-2 md:flex',
    variants: { retry: { true: 'flex', false: 'hidden' } },
  });

  function behavior(enabled: boolean) {
    if (enabled) return { disabled: false, motion: 'subtle' } as const;
    return { disabled: true, motion: 'none' } as const;
  }

  const forward = $derived.by(() => {
    if (retry)
      return {
        label: 'Retry',
        icon: 'heroicons:arrow-path',
        run: retry,
        enabled: true,
      };
    return {
      label: 'Next post',
      icon: 'heroicons:chevron-down',
      run: onNext,
      enabled: hasNext,
    };
  });
</script>

<div class={controls({ retry: Boolean(retry), class: className })}>
  <Button
    variant="glass-dark"
    size="icon"
    rounded="full"
    {...behavior(hasPrev)}
    class="hidden md:inline-flex"
    onclick={onPrev}
    aria-label="Previous post"
  >
    <Icon icon="heroicons:chevron-up" class="w-5 h-5" />
  </Button>

  <Button
    variant="glass-dark"
    size="icon"
    rounded="full"
    {...behavior(forward.enabled)}
    onclick={forward.run}
    aria-label={forward.label}
  >
    <Icon icon={forward.icon} class="w-5 h-5" />
  </Button>
</div>
