<script lang="ts">
  import { CopyContainer } from '@slink/feature/Text';
  import { Shortcut } from '@slink/ui/components';
  import { Button } from '@slink/ui/components/button';
  import * as DropdownMenu from '@slink/ui/components/dropdown-menu/index.js';

  import { page } from '$app/state';
  import Icon from '@iconify/svelte';
  import { cubicOut } from 'svelte/easing';
  import { scale } from 'svelte/transition';

  import type { ShareFormat } from '@slink/lib/settings';

  import { ShareFormatCopyState } from '../ShareFormat/ShareFormatCopyState.svelte';
  import ShareFormatMenu from '../ShareFormat/ShareFormatMenu.svelte';
  import { copyWithFormat } from '../ShareFormat/copyWithFormat';
  import {
    type ShareFormatDescriptor,
    getShareFormat,
  } from '../ShareFormat/shareFormats.language';

  interface Props {
    value: string;
    shareUrl?: string;
    imageAlt?: string;
    isLoading?: boolean;
    onBeforeCopy?: () => Promise<string | void>;
  }

  let {
    value,
    shareUrl,
    imageAlt = 'Image',
    isLoading = false,
    onBeforeCopy,
  }: Props = $props();

  const settings = $derived(page.data.settings);
  let displayValue = $derived(shareUrl ?? value);

  let selectedFormat = $derived(settings.share.format);

  const setSelectedFormat = (format: ShareFormat) => {
    settings.share.format = format;
  };

  const getSelectedFormat = (): ShareFormatDescriptor =>
    getShareFormat(selectedFormat);

  const resolveUrl = async (): Promise<string> => {
    if (!onBeforeCopy) {
      return shareUrl ?? value;
    }

    const result = await onBeforeCopy();

    if (result) {
      return result;
    }

    throw new Error('Share link is not available');
  };

  const formatCopy = new ShareFormatCopyState(
    (format) =>
      copyWithFormat(
        format,
        { content: () => value, share: resolveUrl },
        imageAlt,
      ),
    2000,
  );
</script>

{#snippet actions(loading: boolean)}
  <div class="inline-flex items-stretch">
    <Button
      class="transition-all duration-200 text-sm rounded-r-none! border-r border-on-info/20"
      variant="primary"
      size="xs"
      rounded="sm"
      disabled={formatCopy.copied || loading || formatCopy.copying}
      onclick={() => formatCopy.copy(selectedFormat)}
    >
      {#if loading || formatCopy.copying}
        <div
          class="flex items-center gap-1.5"
          in:scale={{ duration: 150, easing: cubicOut }}
        >
          <Icon icon="lucide:loader-2" class="h-3.5 w-3.5 animate-spin" />
          <span>{formatCopy.copying ? 'Copying...' : 'Signing...'}</span>
        </div>
      {:else if formatCopy.copied}
        <div
          class="flex items-center gap-1.5"
          in:scale={{ duration: 150, easing: cubicOut }}
        >
          <Icon icon="lucide:check" class="h-3.5 w-3.5" />
          <span>Copied</span>
        </div>
      {:else}
        <div class="flex items-center gap-1.5">
          <Icon icon="lucide:copy" class="h-3.5 w-3.5" />
          <span>Copy</span>
        </div>
      {/if}
    </Button>

    <DropdownMenu.Root>
      <DropdownMenu.Trigger
        disabled={loading || formatCopy.copying || formatCopy.copied}
      >
        {#snippet child({ props })}
          <Button
            {...props}
            class="rounded-l-none! px-2!"
            variant="primary"
            size="xs"
            rounded="sm"
            disabled={loading || formatCopy.copying || formatCopy.copied}
          >
            <span class="text-xs">{getSelectedFormat().short}</span>
            <Icon icon="ph:caret-down" class="h-3 w-3" />
          </Button>
        {/snippet}
      </DropdownMenu.Trigger>

      <ShareFormatMenu selected={selectedFormat} onSelect={setSelectedFormat} />
    </DropdownMenu.Root>
  </div>
{/snippet}

<CopyContainer value={displayValue} {isLoading} {onBeforeCopy}>
  {#snippet actionSlot(state)}
    {@render actions(state.isLoading)}
  {/snippet}
</CopyContainer>

<div class="hidden">
  <Shortcut
    control
    key="c"
    onHit={() => {
      const selection = window.getSelection();
      if (selection && !selection.isCollapsed) return false;
      formatCopy.copy(selectedFormat);
    }}
  />
</div>
