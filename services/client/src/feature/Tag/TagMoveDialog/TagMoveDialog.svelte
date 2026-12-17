<script lang="ts">
  import { Combobox } from '@slink/ui/components/combobox';
  import type { ComboboxItem } from '@slink/ui/components/combobox';
  import { Dialog, Modal } from '@slink/ui/components/dialog';

  import Icon from '@iconify/svelte';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { use } from '@slink/lib/state';
  import { submission } from '@slink/lib/state/core/submit.svelte';
  import { Tags, descendants } from '@slink/lib/state/entity/tags';
  import { TagManager } from '@slink/lib/state/feed/tags.svelte';

  interface Props {
    tag: Tag;
    open: boolean;
    onOpenChange: (open: boolean) => void;
  }

  let { tag, open = $bindable(), onOpenChange }: Props = $props();

  let selectedParentId = $state('');
  const manager = use(TagManager);
  const submit = submission(
    (id: string, parent: string | null) => manager.moveTag(id, parent),
    {
      success: () => handleOpenChange(false),
      failure: () => {},
    },
  );

  let term = $state<string | null>(null);
  const tagList = use(Tags).query(() => (open ? term : null));

  const excludedIds = $derived(descendants(tag));

  const tagItems = $derived<ComboboxItem[]>(
    tagList.items
      .filter((t) => !excludedIds.has(t.id))
      .map((t) => ({
        value: t.id,
        label: t.name,
        description: t.path,
      })),
  );

  const handleTagSearch = (query: string) => {
    term = query;
  };

  const handleOpenChange = (newOpen: boolean) => {
    if (!newOpen) {
      selectedParentId = '';
    }
    open = newOpen;
    onOpenChange?.(newOpen);
  };

  function handleSubmit(event: Event) {
    event.preventDefault();
    void submit(tag.id, selectedParentId || null);
  }

  function handleCancel() {
    handleOpenChange(false);
  }
</script>

<Dialog {open} onOpenChange={handleOpenChange} size="md" variant="blue">
  {#snippet children()}
    <div class="space-y-6">
      <Modal.Header>
        {#snippet icon()}
          <Icon icon="lucide:arrow-right-left" />
        {/snippet}
        {#snippet title()}Move Tag{/snippet}
        {#snippet description()}
          Move "{tag.name}" to a new parent tag or to root
        {/snippet}
      </Modal.Header>

      <form onsubmit={handleSubmit} class="space-y-6">
        <div class="space-y-5">
          <div class="space-y-3">
            <label
              for="new-parent-tag"
              class="text-sm font-medium text-foreground-soft mb-3 block"
            >
              New Parent Tag
            </label>
            <Combobox
              items={tagItems}
              bind:value={selectedParentId}
              placeholder="Search for parent tag... (empty = root)"
              onSearch={handleTagSearch}
              loading={tagList.loading}
              clearable={true}
              emptyMessage="No matching tags found."
            />
            <p class="text-xs text-foreground-muted">
              Leave empty to move to root level
            </p>
          </div>
        </div>

        <Modal.Footer
          isSubmitting={submit.pending}
          submitText={submit.pending ? 'Moving...' : 'Move Tag'}
          onCancel={handleCancel}
        />
      </form>
    </div>
  {/snippet}
</Dialog>
