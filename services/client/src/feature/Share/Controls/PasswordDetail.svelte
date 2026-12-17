<script lang="ts">
  import { limits } from '@slink/feature/Share/Password';
  import { Share } from '@slink/feature/Share/State/Context';
  import StatusIndicator from '@slink/feature/Share/StatusIndicator/StatusIndicator.svelte';

  import { plural } from '#lib/utils/i18n/index.js';
  import Icon from '@iconify/svelte';
  import { fly } from 'svelte/transition';

  import { use } from '@slink/lib/state';
  import { submission } from '@slink/lib/state/core/submit.svelte';

  import PasswordPicker from './PasswordPicker/PasswordPicker.svelte';
  import { controls } from './Popover.theme';

  interface Props {
    onBack?: () => void;
    onApply?: () => void;
  }

  let { onBack, onApply }: Props = $props();

  const { password } = use(Share);

  const remove = submission(() => password.save(null), {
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
          <span class={detail.title()}>Password</span>
          <StatusIndicator status={password.status} />
        </div>
        {#if password.value}
          <button
            type="button"
            class={detail.removeAction()}
            onclick={() => remove()}
            disabled={password.status === 'saving'}
          >
            Remove
          </button>
        {/if}
      </div>
    </div>
  </div>

  <PasswordPicker autofocus {onApply}>
    {#snippet hint()}
      <p class={detail.footerHint()}>
        At least {plural(limits.password, ['# character', '# characters'])}
      </p>
    {/snippet}
  </PasswordPicker>
</div>
