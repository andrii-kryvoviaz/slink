<script lang="ts">
  import { controls } from '@slink/feature/Share/Controls/Popover.theme';
  import { preset, presets } from '@slink/feature/Share/Expiration';
  import { Share } from '@slink/feature/Share/State/Context';
  import { DatePickerField } from '@slink/ui/components/date-picker';

  import { todayPlusDays } from '#lib/utils/date.svelte.js';
  import { plural } from '#lib/utils/i18n/index.js';
  import { slide } from 'svelte/transition';

  import { use } from '@slink/lib/state';
  import { submission } from '@slink/lib/state/core/submit.svelte';

  interface Props {
    onApply?: () => void;
  }

  let { onApply }: Props = $props();

  const { expiration } = use(Share);

  let customRevealed: boolean = $state(false);

  const active = $derived(preset(expiration.value));
  const saving = $derived(expiration.status === 'saving');

  const date = $derived.by<Date | null>(() => {
    if (expiration.value === null) return null;
    return new Date(expiration.value);
  });

  const isCustomActive = $derived(
    customRevealed || (date !== null && active === null),
  );

  const apply = submission(
    async (value: Date | null) => {
      await expiration.save(value);
      return value;
    },
    {
      success: (value) => {
        if (value !== null) onApply?.();
      },
    },
  );

  const handlePreset = (days: number) => {
    customRevealed = false;
    return apply(todayPlusDays(days));
  };

  const handleCustomSelect = (): void => {
    customRevealed = true;
  };

  const detail = $derived(controls.detail({ chipActive: isCustomActive }));
</script>

<div class={detail.body()}>
  <div class={detail.presets()}>
    {#each presets as days (days)}
      <button
        type="button"
        class={controls.detail({ chipActive: active === days }).chip()}
        onclick={() => handlePreset(days)}
        disabled={saving}
      >
        {plural(days, ['# day', '# days'])}
      </button>
    {/each}
    <button
      type="button"
      class={detail.chip()}
      onclick={handleCustomSelect}
      disabled={saving}
    >
      Custom
    </button>
  </div>

  {#if isCustomActive}
    <div transition:slide={{ duration: 180 }}>
      <DatePickerField
        bind:value={() => date, apply}
        placeholder="Pick a date"
        disabled={saving}
        class={detail.field()}
      />
    </div>
  {/if}
</div>
