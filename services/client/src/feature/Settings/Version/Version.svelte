<script lang="ts">
  import { Badge } from '@slink/feature/Text';
  import { Tooltip, TooltipProvider } from '@slink/ui/components/tooltip';
  import { onMount } from 'svelte';

  import { formatVersion, getVersionInfo } from '#lib/utils/version/index.js';
  import { page } from '$app/state';

  import { Updates } from '@slink/lib/state/UpdateCheck.svelte';
  import { use } from '@slink/lib/state/use';

  import ReleaseModal from './ReleaseModal.svelte';

  interface Props {
    showUpdateIndicator?: boolean;
    className?: string;
  }

  let { showUpdateIndicator = false, className = '' }: Props = $props();

  let showReleaseModal = $state(false);

  const update = use(Updates);
  const versionInfo = $derived(getVersionInfo(page.data.version));

  const release = $derived.by(() => {
    if (update.hasUpdate && update.latestRelease) {
      return update.latestRelease;
    }

    if (!update.hasUpdate && update.latestRelease && versionInfo) {
      const currentVersion = versionInfo.version.replace(/^v/, '');
      const latestVersion = update.latestRelease.tag_name.replace(/^v/, '');

      if (currentVersion === latestVersion) {
        return update.latestRelease;
      }
    }

    return null;
  });

  const isClickable = $derived(showUpdateIndicator && release !== null);

  onMount(async () => {
    if (showUpdateIndicator && versionInfo) {
      await update.checkForUpdates(versionInfo);
    }
  });

  function handleVersionClick() {
    if (isClickable) {
      showReleaseModal = true;
    }
  }
</script>

<TooltipProvider delayDuration={500}>
  <Tooltip variant="default" size="sm" side="top" sideOffset={4}>
    {#snippet trigger()}
      <button
        class={`flex items-center gap-3 ${className} text-left p-1 -m-1 rounded-md hover:bg-muted/30 transition-colors cursor-pointer disabled:cursor-default disabled:hover:bg-transparent`}
        onclick={handleVersionClick}
        disabled={!isClickable}
      >
        <div class="flex items-center gap-2 min-w-0 flex-1">
          {#if versionInfo}
            <span
              class="text-xs font-mono text-foreground/80 tracking-wide truncate hover:text-foreground/90 transition-colors"
            >
              {formatVersion(versionInfo)}
            </span>
          {/if}
          {#if update.hasUpdate}
            <Badge
              variant="default"
              size="xs"
              class="bg-accent-wash dark:bg-accent-wash/20 text-accent-text border-accent-border dark:border-accent-border/30 hover:bg-accent/25 transition-colors"
            >
              Update Available
            </Badge>
          {:else if isClickable}
            <Badge
              variant="default"
              size="xs"
              class="bg-success-wash dark:bg-success-wash/20 text-success-text border-success/30"
            >
              Latest
            </Badge>
          {/if}
        </div>
      </button>
    {/snippet}
    {#if isClickable}
      <span>
        Click to view {update.hasUpdate ? 'update details' : 'release notes'}
      </span>
    {:else}
      <span>Version {versionInfo ? formatVersion(versionInfo) : ''}</span>
    {/if}
  </Tooltip>
</TooltipProvider>

{#if release && versionInfo}
  <ReleaseModal
    bind:open={showReleaseModal}
    {release}
    currentVersion={versionInfo.version}
    hasUpdate={update.hasUpdate}
    onClose={() => (showReleaseModal = false)}
  />
{/if}
