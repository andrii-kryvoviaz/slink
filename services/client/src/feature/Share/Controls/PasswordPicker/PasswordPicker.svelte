<script lang="ts">
  import { PasswordToggle } from '@slink/feature/Auth';
  import { controls } from '@slink/feature/Share/Controls/Popover.theme';
  import * as policy from '@slink/feature/Share/Password';
  import { Share } from '@slink/feature/Share/State/Context';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';
  import { submission } from '@slink/lib/state/core/submit.svelte';

  import { focus } from '@slink/utils/ui';

  interface Props {
    autofocus?: boolean;
    onApply?: () => void;
    hint?: Snippet;
  }

  let { autofocus = false, onApply, hint }: Props = $props();

  const { password } = use(Share);

  let text: string = $state('');
  let revealed: boolean = $state(false);

  const valid = $derived(policy.valid(text));
  const saving = $derived(password.status === 'saving');

  const placeholder = $derived(
    password.value && text.length === 0
      ? 'Replace password'
      : 'Enter a password',
  );

  const save = submission((value: string) => password.save(value), {
    success: () => {
      text = '';
      revealed = false;
      onApply?.();
    },
  });

  const handleInput = (event: Event & { currentTarget: HTMLInputElement }) => {
    text = event.currentTarget.value;
  };

  const toggleReveal = (): void => {
    revealed = !revealed;
  };

  const handleSubmit = (event: SubmitEvent): void => {
    event.preventDefault();

    if (!valid || saving) {
      return;
    }

    void save(text);
  };

  const detail = controls.detail();
</script>

<div class={detail.body()}>
  <form onsubmit={handleSubmit} class="flex flex-col gap-2">
    <div class={detail.fieldRow()}>
      <input
        {@attach focus({ when: () => autofocus })}
        type={revealed ? 'text' : 'password'}
        value={text}
        {placeholder}
        autocomplete="new-password"
        spellcheck="false"
        disabled={saving}
        oninput={handleInput}
        class={detail.fieldInput()}
      />
      <PasswordToggle
        inline
        visible={revealed}
        onclick={toggleReveal}
        size="sm"
      />
      <button
        type="submit"
        class={controls
          .detail({
            setEnabled: valid && !saving,
          })
          .setAction()}
        aria-disabled={!valid}
      >
        Set
      </button>
    </div>
  </form>

  {@render hint?.()}
</div>
