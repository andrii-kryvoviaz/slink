<script lang="ts">
  import * as Toolbar from '@slink/ui/components/toolbar';
  import { Tooltip, type TooltipVariant } from '@slink/ui/components/tooltip';
  import { Button, mergeProps } from 'bits-ui';

  import { guard } from '#lib/utils/http/downloadByLink.js';
  import Icon from '@iconify/svelte';

  import {
    type DownloadButtonSize,
    type DownloadButtonVariant,
    downloadButtonTheme,
    downloadIconTheme,
  } from './DownloadButton.theme';

  interface Props {
    imageUrl: string;
    fileName: string;
    size?: DownloadButtonSize;
    variant?: DownloadButtonVariant;
    tooltipVariant?: TooltipVariant;
  }

  let {
    imageUrl,
    fileName,
    size = 'md',
    variant = 'default',
    tooltipVariant = 'subtle',
  }: Props = $props();

  const download = guard();
  const toolbar = $derived(variant === 'overlay' || variant === 'toolbar');
  const Control = $derived(toolbar ? Toolbar.Button : Button.Root);
</script>

<Tooltip
  side="top"
  sideOffset={6}
  collisionPadding={8}
  variant={tooltipVariant}
>
  {#snippet triggerChild({ props })}
    <Control
      {...mergeProps(props, { onclick: download })}
      href={imageUrl}
      download={fileName}
      class={downloadButtonTheme({ size: toolbar ? null : size, variant })}
      aria-label="Download image"
    >
      <span class="relative flex items-center justify-center">
        <Icon
          icon="ph:download-simple"
          class={downloadIconTheme({ size, variant })}
        />
      </span>
    </Control>
  {/snippet}
  Download
</Tooltip>
