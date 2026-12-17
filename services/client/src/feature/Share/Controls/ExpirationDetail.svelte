<script lang="ts">
  import { timestamp } from '@slink/feature/Share/Expiration';
  import { Share } from '@slink/feature/Share/State/Context';
  import StatusIndicator from '@slink/feature/Share/StatusIndicator/StatusIndicator.svelte';
  import { FormattedDate } from '@slink/feature/Text';

  import Icon from '@iconify/svelte';
  import { fly } from 'svelte/transition';

  import { use } from '@slink/lib/state';
  import { submission } from '@slink/lib/state/core/submit.svelte';

  import ExpirationPicker from './ExpirationPicker/ExpirationPicker.svelte';
  import { controls } from './Popover.theme';

  interface Props {
    onBack?: () => void;
    onApply?: () => void;
  }

  let { onBack, onApply }: Props = $props();

  const { expiration } = use(Share);

  const expiresTimestamp = $derived(timestamp(expiration.value));

  const remove = submission(() => expiration.save(null), {
    success: () => onApply?.(),
  });

  const detail = controls.detail();
</script>

<div in:fly|local={{ x: 6, duration: 120 }} class={detail.root()}>
  <div class={detail.header()}>
    {#if onBack}
      <button
        type="button"
        class={detail.back()}
        onclick={onBack}
        aria-label="Back to options"
      >
        <Icon icon="ph:caret-left" class={detail.backIcon()} />
      </button>
    {/if}

    <div class={detail.labels()}>
      <div class={detail.titleRow()}>
        <div class={detail.titleGroup()}>
          <span class={detail.title()}>Expiration</span>
          <StatusIndicator status={expiration.status} />
        </div>
        {#if expiration.value !== null}
          <button
            type="button"
            class={detail.removeAction()}
            onclick={() => remove()}
            disabled={expiration.status === 'saving'}
          >
            Remove
          </button>
        {/if}
      </div>
    </div>
  </div>

  <div class={detail.body()}>
    <ExpirationPicker {onApply} />

    {#if expiresTimestamp !== null}
      <p class={detail.footerHint()}>
        Link expires <FormattedDate date={expiresTimestamp} showTime={false} />
      </p>
    {/if}
  </div>
</div>
