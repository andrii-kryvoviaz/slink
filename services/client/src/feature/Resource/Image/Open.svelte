<script lang="ts">
  import { Tooltip, TooltipProvider } from '@slink/ui/components/tooltip';

  import Icon from '@iconify/svelte';

  let { href }: { href: string } = $props();
</script>

<TooltipProvider delayDuration={300}>
  <a
    {href}
    target="_blank"
    rel="noopener noreferrer"
    onclick={(e) => e.stopPropagation()}
    class="group/link absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-lg bg-scrim/20 backdrop-blur-sm opacity-0 transition-all duration-200 group-hover:opacity-100 hover:bg-scrim/40 hover:scale-110"
  >
    <Tooltip size="xs" side="left" sideOffset={12}>
      {#snippet trigger()}
        <Icon
          icon="heroicons:arrow-top-right-on-square"
          class="h-4 w-4 text-on-surface-inverse/80 transition-colors duration-200 group-hover/link:text-on-surface-inverse"
        />
      {/snippet}
      Open in new tab
    </Tooltip>
  </a>
</TooltipProvider>
