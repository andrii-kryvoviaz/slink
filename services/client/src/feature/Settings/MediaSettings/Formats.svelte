<script lang="ts">
  import { TogglePills } from '@slink/ui/components/toggle-pills';
  import type { Snippet } from 'svelte';

  import {
    type MediaFormatOption,
    selection,
  } from '@slink/lib/settings/Type/MediaFormat';

  import SettingItem from '../SettingsPane/SettingItem.svelte';

  interface Props {
    options: MediaFormatOption[];
    value: string;
    defaultValue?: string;
    name: string;
    label: Snippet;
    hint: Snippet;
  }

  let {
    options,
    value = $bindable(),
    defaultValue,
    name,
    label,
    hint,
  }: Props = $props();

  const formats = $derived(options.map((option) => option.value));
  const names = $derived(selection.decode(value));
  const chosen = $derived(
    formats.filter((name) => names.includes('all') || names.includes(name)),
  );

  const choose = (next: string[]): void => {
    value = selection.encode(formats.filter((name) => next.includes(name)));
  };
</script>

<SettingItem
  {defaultValue}
  defaultLabel="Default"
  bind:value
  layout="stacked"
  {label}
  {hint}
>
  <TogglePills
    {options}
    bind:value={() => chosen, choose}
    minItems={1}
    aria-label={name}
  />
</SettingItem>
