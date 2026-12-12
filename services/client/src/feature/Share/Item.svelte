<script lang="ts">
  import type { Snippet } from 'svelte';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  import Provider from './Provider/Provider.svelte';
  import { getShareStateRegistry } from './Registry/ShareStateRegistry.svelte';
  import { type ShareState, createShare } from './State/State.svelte';

  interface Props {
    share: ShareListItemResponse;
    onUnpublished: (id: string) => Promise<void> | void;
    onExpiration?: (date: string | null) => void;
    onPassword?: (required: boolean) => void;
    children: Snippet<[ShareState]>;
  }

  let { share, onUnpublished, onExpiration, onPassword, children }: Props =
    $props();

  const registry = getShareStateRegistry();
  const response = () => ({
    shareId: share.shareId,
    shareUrl: share.shareUrl,
    type: share.type,
    created: true,
    expiresAt: share.expiresAt,
    requiresPassword: share.requiresPassword,
  });
  const state = createShare({
    fetchShare: async () => response(),
    initial: response(),
    registry,
    onUnpublished: async (id) => {
      await onUnpublished(id);
      registry?.forget(id);
    },
  });

  $effect(() => {
    if (state.expiration.status === 'saved')
      onExpiration?.(state.expiration.date?.toISOString() ?? null);
  });

  $effect(() => {
    if (state.password.status === 'saved') onPassword?.(state.password.enabled);
  });
</script>

<Provider {state}>
  {@render children(state)}
</Provider>
