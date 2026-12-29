<script lang="ts">
  import { Badge } from '@slink/feature/Text';
  import { Tooltip } from '@slink/ui/components/tooltip';

  import Icon from '@iconify/svelte';

  import type { Moment } from '@slink/api/Response/Common/Fields';

  import { expiryDecision } from './expiryDecision';

  interface Props {
    requiresPassword: boolean;
    expiresAt: Moment | null;
    isExpired: boolean;
  }

  let { requiresPassword, expiresAt, isExpired }: Props = $props();

  const expiry = $derived(expiryDecision(expiresAt, isExpired));
</script>

{#if requiresPassword || expiry}
  <div class="flex items-center gap-1.5">
    {#if requiresPassword}
      <Tooltip side="top" size="sm">
        {#snippet trigger()}
          <Badge variant="indigo" size="xs" class="gap-1 leading-none">
            <Icon icon="ph:lock-simple" class="h-3 w-3" />
            <span>Protected</span>
          </Badge>
        {/snippet}
        <div class="flex items-start gap-2">
          <Icon
            icon="ph:lock-simple"
            class="h-3.5 w-3.5 mt-0.5 shrink-0 text-accent"
          />
          <span>Password required to open this link</span>
        </div>
      </Tooltip>
    {/if}

    {#if expiry}
      <Tooltip side="top" size="sm">
        {#snippet trigger()}
          <Badge variant={expiry.tone} size="xs" class="gap-1 leading-none">
            <Icon icon="ph:clock" class="h-3 w-3" />
            <span>{expiry.narrow}</span>
          </Badge>
        {/snippet}
        <div class="flex items-start gap-2">
          <Icon
            icon="ph:clock"
            class="h-3.5 w-3.5 mt-0.5 shrink-0 opacity-70"
          />
          <div class="flex flex-col gap-0.5">
            {#if expiry.expired}
              <span class="whitespace-nowrap">
                Expired on {expiry.longDate}
              </span>
            {:else}
              <span class="whitespace-nowrap">
                Expires on {expiry.longDate}
              </span>
            {/if}
            <span class="text-[11px] opacity-70">{expiry.relative}</span>
          </div>
        </div>
      </Tooltip>
    {/if}
  </div>
{/if}
