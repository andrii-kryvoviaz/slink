<script lang="ts">
  import * as Toolbar from '@slink/ui/components/toolbar';
  import { Tooltip, type TooltipVariant } from '@slink/ui/components/tooltip';
  import { mergeProps } from 'bits-ui';

  import Icon from '@iconify/svelte';

  import type { MediaItem } from '@slink/api/Response';

  import type { ShareFormat } from '@slink/lib/settings';
  import { use } from '@slink/lib/state';
  import { Copy } from '@slink/lib/state/core/copy.svelte';
  import { Shares } from '@slink/lib/state/shares.svelte';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  import { toast } from '@slink/utils/ui/toast-sonner.svelte';

  import SplitCopyControl from '../ShareFormat/SplitCopyControl.svelte';
  import { copyImageWithFormat } from '../ShareFormat/copyImageWithFormat';
  import {
    type CopyLinkButtonVariant,
    copyLinkIconVariants,
  } from './CopyLinkButton.theme';

  interface Props {
    image: MediaItem;
    variant?: CopyLinkButtonVariant;
    tooltipVariant?: TooltipVariant;
  }

  let {
    image,
    variant = 'toolbar',
    tooltipVariant = 'subtle',
  }: Props = $props();

  const shares = use(Shares);
  const resolve = async (id: string) => {
    try {
      return await shares.publish({ imageId: id });
    } catch (error) {
      if (shares.active) toast.error(messages.image.failedToGenerateShareLink);
      throw error;
    }
  };

  const formatCopy = use(Copy<ShareFormat>, {
    write: (format) => copyImageWithFormat(image, format, shares, resolve),
  });

  const isDisabled = $derived(formatCopy.copying || formatCopy.copied);

  const classes = $derived(copyLinkIconVariants({ variant }));
</script>

<Toolbar.Group>
  <SplitCopyControl
    tone="dark"
    type={image.type}
    caretDisabled={formatCopy.copying}
    onCopy={formatCopy.copy}
  >
    {#snippet main({ selectedFormat, select })}
      <Tooltip
        side="top"
        sideOffset={6}
        collisionPadding={8}
        variant={tooltipVariant}
      >
        {#snippet triggerChild({ props })}
          <Toolbar.Button
            {...mergeProps(props, {
              onclick: () => select(selectedFormat),
            })}
            class="group"
            active={formatCopy.copied}
            disabled={isDisabled}
            aria-label={formatCopy.copied ? 'Copied' : 'Copy link'}
            aria-live="polite"
          >
            {#if formatCopy.copied}
              <Icon icon="lucide:check" class={classes.icon()} />
            {:else}
              <Icon icon="ph:link" class={classes.icon()} />
            {/if}
          </Toolbar.Button>
        {/snippet}
        {#if formatCopy.copied}Copied{:else}Copy link{/if}
      </Tooltip>
    {/snippet}
    {#snippet caret({ props })}
      <Toolbar.Button
        {...props}
        class="w-[26px]"
        disabled={formatCopy.copying}
        aria-label="Copy link format"
      >
        <Icon icon="ph:caret-down" class={classes.caretIcon()} />
      </Toolbar.Button>
    {/snippet}
  </SplitCopyControl>
</Toolbar.Group>
