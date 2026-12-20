<script lang="ts">
  import { controls } from '@slink/feature/Share/Controls/Popover.theme';
  import { Panel } from '@slink/feature/Share/Controls/panel.svelte';
  import { Share } from '@slink/feature/Share/State/Context';
  import { Button } from '@slink/ui/components/button';

  import Icon from '@iconify/svelte';
  import { fly } from 'svelte/transition';

  import { use } from '@slink/lib/state';

  const share = use(Share);
  const panel = use(Panel);

  const confirm = (): void => {
    if (share.unpublishing) return;
    void share.unpublish().then(panel.close, () => {});
  };

  const detail = controls.detail();
</script>

<div in:fly|local={{ x: 6, duration: 120 }} class={detail.root()}>
  <div class={detail.header()}>
    <button
      type="button"
      class={detail.back()}
      onclick={panel.back}
      aria-label="Back to options"
      disabled={share.unpublishing}
    >
      <Icon icon="ph:caret-left" class={detail.backIcon()} />
    </button>

    <div class={detail.labels()}>
      <span class={detail.title()}>Unpublish</span>
      <span class={detail.description()}>
        The link will stop working for anyone who has it.
      </span>
    </div>
  </div>

  <div class="flex gap-2">
    <Button
      variant="outline"
      size="sm"
      rounded="md"
      onclick={panel.back}
      disabled={share.unpublishing}
      class="flex-1"
    >
      Cancel
    </Button>
    <Button
      variant="danger"
      size="sm"
      rounded="md"
      onclick={confirm}
      loading={share.unpublishing}
      class="flex-1"
    >
      {#snippet leftIcon()}
        <Icon icon="ph:eye-slash" class="h-4 w-4" />
      {/snippet}
      Unpublish
    </Button>
  </div>
</div>
