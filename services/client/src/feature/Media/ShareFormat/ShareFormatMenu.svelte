<script lang="ts">
  import CheckIcon from '@lucide/svelte/icons/check';
  import * as DropdownMenu from '@slink/ui/components/dropdown-menu/index.js';

  import Icon from '@iconify/svelte';

  import type { MediaItem } from '@slink/api/Response';

  import type { ShareFormat } from '@slink/lib/settings';

  import {
    type ShareFormatMenuTone,
    shareFormatMenuTheme,
  } from './ShareFormatMenu.theme';
  import { effectiveFormat, offeredFormats } from './shareFormats.language';

  interface Props {
    selected: ShareFormat;
    onSelect: (format: ShareFormat) => void;
    type: MediaItem['type'];
    tone?: ShareFormatMenuTone;
  }

  let { selected, onSelect, type, tone = 'default' }: Props = $props();

  const classes = $derived(shareFormatMenuTheme({ tone }));
  const formats = $derived(offeredFormats(type));
  const marked = $derived(effectiveFormat(selected, type));
</script>

<DropdownMenu.Content align="end" sideOffset={8} class={classes.content()}>
  {#each formats as format (format.id)}
    <DropdownMenu.Item
      class={classes.item()}
      onSelect={() => onSelect(format.id)}
    >
      <span
        class="pointer-events-none absolute left-2 flex size-3.5 items-center justify-center"
      >
        <CheckIcon
          class="size-4 {marked !== format.id ? 'text-transparent' : ''}"
        />
      </span>
      <Icon icon={format.icon} />
      <span>{format.label}</span>
    </DropdownMenu.Item>
  {/each}
</DropdownMenu.Content>
