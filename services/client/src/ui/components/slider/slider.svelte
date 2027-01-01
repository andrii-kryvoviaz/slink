<script lang="ts">
  import { Slider as SliderPrimitive } from 'bits-ui';

  import { cn } from '@slink/utils/ui';

  import { sliderTheme } from './slider.theme';

  type Props = {
    value: number;
    max: number;
    step?: number;
    label: string;
    class?: string;
    onValueChange: (value: number) => void;
  };

  let {
    value,
    max,
    step = 1,
    label,
    class: className,
    onValueChange,
  }: Props = $props();

  const theme = sliderTheme();
</script>

<SliderPrimitive.Root
  type="single"
  {value}
  {max}
  {step}
  {onValueChange}
  data-slot="slider"
  class={cn(
    'relative flex w-full touch-none select-none items-center',
    className,
  )}
>
  <span data-slot="slider-track" class={theme.track()}>
    <SliderPrimitive.Range class={theme.range()} />
  </span>
  <SliderPrimitive.Thumb index={0} aria-label={label} class={theme.thumb()} />
</SliderPrimitive.Root>
