<script lang="ts">
  import { ToggleGroup } from '@slink/ui/components';
  import type { ToggleGroupOption } from '@slink/ui/components';

  import Icon from '@iconify/svelte';

  import { features } from '@slink/lib/settings';

  import { formatOptions } from './FormatPicker.types';

  interface Props {
    value: string;
    originalFormat?: string;
    isAnimated?: boolean;
    on?: {
      change: (format: string) => void;
    };
  }

  let { value, originalFormat = '', isAnimated = false, on }: Props = $props();

  const known = $derived(formatOptions(features.formats));
  const options = $derived(
    known
      .filter((opt) => !opt.extensions.includes(originalFormat.toLowerCase()))
      .map((opt): ToggleGroupOption<string> => ({
        value: opt.value,
        label:
          opt.value === 'original' && originalFormat
            ? `${opt.label} (${originalFormat.toUpperCase()})`
            : opt.label,
      })),
  );

  const showAnimationWarning = $derived.by(() => {
    if (!isAnimated) {
      return false;
    }

    const option = known.find((opt) => opt.value === value);

    return !(option?.supportsAnimation ?? false);
  });

  const handleValueChange = (format: string) => {
    on?.change(format);
  };
</script>

<div class="space-y-3 w-fit">
  <ToggleGroup
    {value}
    {options}
    onValueChange={handleValueChange}
    size="sm"
    aria-label="Image format selection"
  />

  {#if showAnimationWarning}
    <div
      class="flex items-center gap-2 rounded-md bg-warning/10 px-3 py-2 text-xs text-warning-strong"
    >
      <Icon icon="ph:warning" class="h-4 w-4 shrink-0" />
      <span>Converting to {value.toUpperCase()} will remove animation</span>
    </div>
  {/if}
</div>
