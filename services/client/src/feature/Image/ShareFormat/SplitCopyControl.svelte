<script lang="ts">
  import * as DropdownMenu from '@slink/ui/components/dropdown-menu/index.js';
  import type { Snippet } from 'svelte';

  import { page } from '$app/state';

  import type { MediaItem } from '@slink/api/Response';

  import type { ShareFormat } from '@slink/lib/settings';

  import ShareFormatMenu from './ShareFormatMenu.svelte';
  import type { ShareFormatMenuTone } from './ShareFormatMenu.theme';

  interface Props {
    onCopy: (format: ShareFormat) => void | Promise<void>;
    type: MediaItem['type'];
    tone?: ShareFormatMenuTone;
    open?: boolean;
    showCaret?: boolean;
    caretDisabled?: boolean;
    main: Snippet<
      [{ selectedFormat: ShareFormat; select: (format: ShareFormat) => void }]
    >;
    caret: Snippet<[{ props: Record<string, unknown> }]>;
  }

  let {
    onCopy,
    type,
    tone = 'default',
    open = $bindable(false),
    showCaret = true,
    caretDisabled = false,
    main,
    caret,
  }: Props = $props();

  const selectedFormat = $derived(page.data.settings.share.format);

  const select = (format: ShareFormat) => {
    page.data.settings.share.format = format;
    onCopy(format);
  };
</script>

{#if showCaret}
  <DropdownMenu.Root bind:open>
    {@render main({ selectedFormat, select })}
    <DropdownMenu.Trigger disabled={caretDisabled}>
      {#snippet child({ props })}
        {@render caret({ props })}
      {/snippet}
    </DropdownMenu.Trigger>
    <ShareFormatMenu
      {tone}
      {type}
      selected={selectedFormat}
      onSelect={select}
    />
  </DropdownMenu.Root>
{:else}
  {@render main({ selectedFormat, select })}
{/if}
