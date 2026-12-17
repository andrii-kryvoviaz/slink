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
  import { Panel } from './panel.svelte';

  const { password } = use(Share);
  const panel = use(Panel);

  const remove = submission(() => password.save(null), {
    success: panel.back,
  });

  const detail = controls.detail();
</script>

<div in:fly|local={{ x: 6, duration: 120 }} class={detail.root()}>
  <div class={detail.header()}>
    <button
      type="button"
      class={detail.back()}
      onclick={panel.back}
      aria-label="Back to options"
    >
      <Icon icon="ph:caret-left" class={detail.backIcon()} />
    </button>

    <div class={detail.labels()}>
      <div class={detail.titleRow()}>
        <div class={detail.titleGroup()}>
          <span class={detail.title()}>Password</span>
          <StatusIndicator
            status={password.status}
            titles={{
              saving: 'Saving password',
              error: 'Failed to save password',
              saved: 'Saved',
            }}
          />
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

  <PasswordPicker autofocus onApply={panel.back}>
    {#snippet hint()}
      <p class={detail.footerHint()}>
        At least {plural(limits.password, ['# character', '# characters'])}
      </p>
    {/snippet}
  </PasswordPicker>
</div>
