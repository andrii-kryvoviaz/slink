<script lang="ts">
  import { Notice, Subtitle, Title } from '@slink/feature/Text';
  import { ApiKeyCard, ApiKeyList } from '@slink/feature/User';
  import { SplitButton } from '@slink/ui/components/split-button';

  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import { StateProvider, use } from '@slink/lib/state';
  import { Creation, Keys } from '@slink/lib/state/ApiKeyStore.svelte';

  import type { PageProps } from './$types';
  import Create from './Create.svelte';

  let { data }: PageProps = $props();

  const keys = use(Keys);
  let session = $state.raw<object | null>(null);
</script>

<svelte:head>
  <title>Integrations | Slink</title>
</svelte:head>

<section in:fade={{ duration: 300 }}>
  <div class="flex flex-col px-4 py-6 sm:px-6 w-full max-w-4xl">
    <div class="mb-8 space-y-6" in:fade={{ duration: 400, delay: 100 }}>
      <div class="flex items-center justify-between w-full">
        <div class="flex-1 min-w-0">
          <Title>Integrations</Title>
          <Subtitle>
            Connect Slink with ShareX and other tools via API keys
          </Subtitle>
        </div>
        <SplitButton onclick={() => (session = {})}>
          Create
          {#snippet aside()}
            <Icon icon="lucide:plus" class="w-3.5 h-3.5" />
          {/snippet}
        </SplitButton>
      </div>
    </div>

    {#if !data.externalUploadAutoPublish}
      <Notice variant="info" appearance="bordered" size="md" class="mb-6">
        <p>
          By default, API uploads aren't auto-published.
          <a
            href="/preferences"
            class="font-semibold underline underline-offset-2 decoration-2 hover:no-underline transition-all"
          >
            Enable in Preferences
          </a>
        </p>
      </Notice>
    {/if}

    <ApiKeyList
      apiKeys={keys.items}
      isLoading={keys.loading}
      onDeleteConfirm={(key) => keys.revoke(key.id)}
      isRevoking={keys.revoke.pending}
    >
      {#snippet apiKeyCard({ apiKey, onDeleteConfirm, isRevoking })}
        <ApiKeyCard {apiKey} {isRevoking} {onDeleteConfirm} />
      {/snippet}
    </ApiKeyList>
  </div>
</section>

{#each session ? [session] : [] as request (request)}
  <StateProvider slices={{ Creation }}>
    <Create
      open={() => session === request}
      dismiss={() => {
        if (session === request) session = null;
      }}
    />
  </StateProvider>
{/each}
