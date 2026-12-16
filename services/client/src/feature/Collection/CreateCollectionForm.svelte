<script lang="ts" generics="Value">
  import { Modal } from '@slink/ui/components/dialog';
  import { Input } from '@slink/ui/components/input';
  import { Label } from '@slink/ui/components/label';

  import Icon from '@iconify/svelte';

  import type { CreateCollectionRequest } from '@slink/api/Resources/CollectionResource';

  import { submission } from '@slink/lib/state/core/submit.svelte';

  import { Key } from '@slink/utils/ui';

  interface Props {
    mode?: 'create' | 'edit';
    open: boolean;
    identity?: string;
    initialData?: { name: string; description?: string };
    onSubmit: (data: CreateCollectionRequest) => Promise<Value>;
    onCreated: (item: Value) => void | Promise<void>;
    onError?: (error: Error | undefined) => void;
    onCancel: () => void;
  }

  let {
    mode = 'create',
    open,
    identity,
    initialData,
    onSubmit,
    onCreated,
    onError,
    onCancel,
  }: Props = $props();

  const submit = submission((data: CreateCollectionRequest) => onSubmit(data), {
    success: (item) => onCreated(item),
    get failure() {
      return onError;
    },
    active: () => open,
    key: () => identity,
  });

  let formData = $state({
    name: initialData?.name ?? '',
    description: initialData?.description ?? '',
  });

  function handleSubmit(event: Event) {
    event.preventDefault();
    void submit({
      name: formData.name.trim(),
      description: formData.description.trim() || undefined,
    });
  }

  function handleKeydown(event: KeyboardEvent) {
    if (event.key === Key.Enter && !event.shiftKey && !submit.pending) {
      event.preventDefault();
      handleSubmit(event);
    }
  }
</script>

<div class="space-y-6">
  <Modal.Header>
    {#snippet icon()}
      {#if mode === 'edit'}
        <Icon icon="lucide:pencil" />
      {:else}
        <Icon icon="lucide:folder-plus" />
      {/if}
    {/snippet}
    {#snippet title()}{#if mode === 'edit'}Edit Collection{:else}Create
        Collection{/if}{/snippet}
    {#snippet description()}
      {#if mode === 'edit'}
        Update your collection details
      {:else}
        Organize your images into a shareable collection
      {/if}
    {/snippet}
  </Modal.Header>

  <form onsubmit={handleSubmit} class="space-y-6">
    <div class="space-y-5">
      <Input
        label="Collection Name"
        bind:value={formData.name}
        placeholder="e.g., Summer Vacation, Portfolio"
        error={submit.errors.name}
        maxlength={100}
        size="md"
        rounded="lg"
        required
        onkeydown={handleKeydown}
      >
        {#snippet leftIcon()}
          <Icon icon="lucide:folder" class="h-4 w-4 text-foreground-subtle" />
        {/snippet}
      </Input>

      <div>
        <div class="flex items-baseline justify-between mb-3">
          <Label>Description</Label>
          <span class="text-xs font-normal text-foreground-subtle">
            Optional
          </span>
        </div>
        <textarea
          bind:value={formData.description}
          placeholder="What's this collection about?"
          maxlength={500}
          rows={3}
          class="border-border bg-background dark:bg-input/30 placeholder:text-foreground-muted shadow-xs flex w-full min-w-0 rounded-lg border px-4 py-2.5 text-base outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] resize-none md:text-sm"
          aria-invalid={submit.errors.description ? true : undefined}
        ></textarea>
        {#if submit.errors.description}
          <p class="mt-1.5 text-xs text-accent-strong">
            {submit.errors.description}
          </p>
        {/if}
      </div>
    </div>

    {#if mode === 'create'}
      <Modal.Notice variant="info" appearance="plain">
        {#snippet icon()}
          <Icon icon="lucide:info" />
        {/snippet}
        {#snippet message()}
          Share the whole collection with one link. Add or remove images at any
          time.
        {/snippet}
      </Modal.Notice>
    {/if}

    <Modal.Footer
      isSubmitting={submit.pending}
      submitText={mode === 'edit' ? 'Save Changes' : 'Create Collection'}
      submitDisabled={!formData.name.trim()}
      {onCancel}
    />
  </form>
</div>
