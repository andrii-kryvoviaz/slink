<script lang="ts">
  import * as Control from '@slink/ui/components/control';

  import { use } from '@slink/lib/state';

  import ShareFormatMenu from '../ShareFormat/ShareFormatMenu.svelte';
  import { State } from './State.svelte';

  interface Props {
    active?: boolean;
  }

  let { active = true }: Props = $props();

  const actions = use(State);
  const { link } = actions;

  const label = $derived.by(() => {
    if (link.copied) return 'Copied';
    return 'Copy link';
  });
</script>

<Control.Group>
  <Control.Item {label} action={actions.copy} done={link.copied}>
    <Control.Icon name="tabler:link" />
  </Control.Item>
  {#if active}
    <Control.Options
      label="Copy link options"
      disabled={link.pending || link.copied}
    >
      {#snippet children(tone)}
        <ShareFormatMenu
          {tone}
          type={actions.item.type}
          selected={actions.format}
          onSelect={actions.choose}
        />
      {/snippet}
    </Control.Options>
  {/if}
</Control.Group>
