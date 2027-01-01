<script lang="ts">
  import { cva } from 'class-variance-authority';

  import { formatDate } from '#lib/utils/date.svelte.js';
  import { navigateToUrl } from '#lib/utils/navigation/navigate.js';
  import Icon from '@iconify/svelte';

  import BaseToast from './BaseToast.svelte';

  const viewButton = cva([
    'group inline-flex w-fit items-center gap-1.5 self-start rounded-lg px-2.5 py-1.5 text-xs font-medium transition-colors duration-200',
    'text-accent-text bg-accent/15 hover:bg-accent/25',
    'focus:outline-none focus-visible:ring-2 focus-visible:ring-accent/30',
  ]);

  interface Duplicate {
    uploadedAt: string;
    url?: string;
  }

  interface Props {
    message?: string;
    data?: Record<string, unknown>;
    oncloseToast?: () => void;
  }

  let { message = '', data, oncloseToast }: Props = $props();

  let duplicate = $derived(data as Duplicate | undefined);

  let uploadedDate = $derived(
    duplicate ? formatDate(duplicate.uploadedAt).toLowerCase() : '',
  );

  const view = () => {
    if (duplicate?.url) {
      navigateToUrl(duplicate.url);
    }
  };
</script>

<BaseToast variant="accent" icon="heroicons:document-duplicate" {oncloseToast}>
  <div class="flex flex-col gap-3">
    <span class="text-sm font-medium text-accent-text">Already uploaded</span>

    {#if duplicate}
      <div
        class="flex flex-wrap items-center gap-x-2 gap-y-1.5 text-sm text-accent-text"
      >
        <span>This file was already uploaded {uploadedDate}.</span>
        {#if duplicate.url}
          <button type="button" onclick={view} class={viewButton()}>
            <span>View media</span>
            <Icon
              icon="ph:arrow-right"
              class="h-3.5 w-3.5 transition-transform duration-200 group-hover:translate-x-0.5"
            />
          </button>
        {/if}
      </div>
    {:else}
      <p class="text-sm text-accent-text">
        {message}
      </p>
    {/if}
  </div>
</BaseToast>
