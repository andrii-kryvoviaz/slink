<script lang="ts">
  import { Combobox } from '@slink/ui/components/combobox';
  import type { ComboboxItem } from '@slink/ui/components/combobox';
  import { Modal } from '@slink/ui/components/dialog';
  import { Input } from '@slink/ui/components/input';

  import Icon from '@iconify/svelte';

  import type { CreateTagRequest, Tag } from '@slink/api/Resources/TagResource';

  import { TagListState } from '@slink/lib/state/TagListState.svelte';
  import { submission } from '@slink/lib/state/core/submit.svelte';

  import { Key } from '@slink/utils/ui';

  interface Props {
    open: boolean;
    onSubmit: (data: CreateTagRequest) => Promise<Tag>;
    onCreated: (item: Tag) => void | Promise<void>;
    onCancel: () => void;
    initialData?: { name?: string };
  }

  let { open, onSubmit, onCreated, onCancel, initialData }: Props = $props();

  const submit = submission((data: CreateTagRequest) => onSubmit(data), {
    success: (item) => onCreated(item),
    active: () => open,
  });

  let name = $state(initialData?.name ?? '');
  let selectedParentTagId = $state('');

  const tagList = TagListState.create();

  const tagItems = $derived<ComboboxItem[]>(
    (tagList?.tags ?? []).map((tag) => ({
      value: tag.id,
      label: tag.name,
      description: tag.path,
    })),
  );

  const handleTagSearch = (query: string) => {
    tagList?.load(query);
  };

  function handleSubmit(event: Event) {
    event.preventDefault();
    const data = {
      name: name.trim(),
      parentId: selectedParentTagId || undefined,
    };
    void submit(data);
  }

  function handleKeydown(event: KeyboardEvent) {
    if (event.key === Key.Enter && !submit.pending) {
      event.preventDefault();
      handleSubmit(event);
    }
  }
</script>

<div class="space-y-6">
  <Modal.Header>
    {#snippet icon()}
      <Icon icon="lucide:tag" />
    {/snippet}
    {#snippet title()}Create Tag{/snippet}
    {#snippet description()}Add a new tag to organize your images{/snippet}
  </Modal.Header>

  <form onsubmit={handleSubmit} class="space-y-6">
    <div class="space-y-5">
      <Input
        label="Tag Name"
        bind:value={name}
        placeholder="e.g., Nature, Photography, Art"
        error={submit.errors.name}
        size="md"
        rounded="lg"
        required
        onkeydown={handleKeydown}
      >
        {#snippet leftIcon()}
          <Icon
            icon="lucide:hash"
            class="h-4 w-4 text-foreground-subtle dark:text-foreground-muted"
          />
        {/snippet}
      </Input>

      <div class="space-y-3">
        <div class="flex items-baseline justify-between mb-3">
          <label
            for="parent-tag"
            class="text-sm font-medium text-foreground-soft"
          >
            Parent Tag
          </label>
          <span class="text-xs font-normal text-foreground-subtle">
            Optional
          </span>
        </div>
        <Combobox
          items={tagItems}
          bind:value={selectedParentTagId}
          placeholder="Search for parent tag..."
          onSearch={handleTagSearch}
          loading={tagList?.isLoading ?? false}
          clearable={true}
          emptyMessage="No matching tags found."
        />
      </div>
    </div>

    <Modal.Notice variant="info" appearance="plain">
      {#snippet icon()}
        <Icon icon="lucide:info" />
      {/snippet}
      {#snippet message()}
        Parent tags create a hierarchy. You can move tags or create sub-tags
        later.
      {/snippet}
    </Modal.Notice>

    <Modal.Footer
      isSubmitting={submit.pending}
      submitText={submit.pending ? 'Creating...' : 'Create Tag'}
      submitDisabled={!name.trim()}
      {onCancel}
    />
  </form>
</div>
