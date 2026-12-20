<script lang="ts">
  import ExpirationPicker from '@slink/feature/Share/Controls/ExpirationPicker/ExpirationPicker.svelte';
  import PasswordPicker from '@slink/feature/Share/Controls/PasswordPicker/PasswordPicker.svelte';
  import { controls } from '@slink/feature/Share/Controls/Popover.theme';
  import { abbreviate, timestamp } from '@slink/feature/Share/Expiration';
  import { limits } from '@slink/feature/Share/Password';
  import { Share } from '@slink/feature/Share/State/Context';
  import { FormattedDate } from '@slink/feature/Text';
  import type { Snippet } from 'svelte';

  import { plural } from '#lib/utils/i18n/index.js';

  import { use } from '@slink/lib/state';

  import ChipPopover from './ChipPopover.svelte';

  interface Props {
    prepend?: Snippet;
  }

  let { prepend }: Props = $props();

  const { expiration, password } = use(Share);

  const chip = $derived.by<{ set: boolean; label: string }>(() => {
    const short = abbreviate(expiration.value);

    if (short === null) {
      return { set: false, label: 'Expiration' };
    }

    if (short.kind === 'expired') {
      return { set: true, label: 'Expired' };
    }

    if (short.kind === 'today') {
      return { set: true, label: 'Today' };
    }

    return { set: true, label: short.label };
  });

  const passwordSet = $derived(password.value);

  const expiresTimestamp = $derived(timestamp(expiration.value));

  const detail = controls.detail();
</script>

<div class="flex flex-wrap items-center gap-2">
  {@render prepend?.()}

  <ChipPopover
    state={chip.set ? 'set' : 'ghost'}
    label={chip.label}
    removeLabel="Remove expiration"
    onRemove={() => expiration.save(null)}
  >
    {#snippet children({ close })}
      <div class={detail.root()}>
        <ExpirationPicker onApply={close} />
        {#if expiresTimestamp !== null}
          <p class={detail.footerHint()}>
            Link expires <FormattedDate
              date={expiresTimestamp}
              showTime={false}
            />
          </p>
        {/if}
      </div>
    {/snippet}
  </ChipPopover>

  <ChipPopover
    state={passwordSet ? 'set' : 'ghost'}
    label={passwordSet ? 'Protected' : 'Password'}
    removeLabel="Remove password"
    onRemove={() => password.save(null)}
  >
    {#snippet children({ close })}
      <div class={detail.root()}>
        <PasswordPicker autofocus onApply={close}>
          {#snippet hint()}
            <p class={detail.footerHint()}>
              At least {plural(limits.password, [
                '# character',
                '# characters',
              ])}
            </p>
          {/snippet}
        </PasswordPicker>
      </div>
    {/snippet}
  </ChipPopover>
</div>
