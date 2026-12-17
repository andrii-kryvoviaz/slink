<script lang="ts">
  import { Loader } from '@slink/feature/Layout';
  import { SettingsSection } from '@slink/feature/Settings';
  import { Button } from '@slink/ui/components/button';
  import { type Snippet, tick } from 'svelte';

  import { use } from '@slink/lib/state';
  import type { Model } from '@slink/lib/state/SettingsPage.svelte';

  import { Form } from './SettingItem.svelte';

  interface Props {
    model: Model;
    title?: Snippet;
    description?: Snippet;
    children?: Snippet<[Record<string, string>]>;
    actions?: Snippet;
  }

  let { model, title, description, children, actions }: Props = $props();
  let element: HTMLFormElement | undefined = $state();

  use.provide(Form, {
    get pending() {
      return model.pending;
    },
    async save() {
      await tick();
      if (!element?.reportValidity()) return false;
      return model.save();
    },
  });

  const handleSubmit = (event: SubmitEvent) => {
    event.preventDefault();

    void model.save();
  };
</script>

<SettingsSection {title} {description}>
  {#snippet body(cards: Snippet)}
    <form method="POST" bind:this={element} onsubmit={handleSubmit}>
      {@render cards()}

      <div class="flex items-center justify-end gap-3 pt-4">
        {#if model.pending}
          <div class="flex items-center gap-2 text-sm text-foreground-muted">
            <Loader variant="minimal" size="xs" />
            <span>Saving...</span>
          </div>
        {/if}

        {#if actions}
          {@render actions?.()}
        {/if}

        <Button
          type="submit"
          variant="soft-blue"
          rounded="full"
          size="sm"
          disabled={model.pending}
        >
          Save Changes
        </Button>
      </div>
    </form>
  {/snippet}

  {@render children?.(model.errors)}
</SettingsSection>
