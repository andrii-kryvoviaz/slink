<script lang="ts">
  import { BannerContainer } from '@slink/feature/Layout';
  import * as Share from '@slink/feature/Share';
  import type { Share as Shared } from '@slink/feature/Share';
  import {
    CollectionPrompt,
    ExifBanner,
    GuestBanner,
    Success,
  } from '@slink/feature/Upload';
  import { Exif } from '@slink/feature/Upload/ExifBanner/ExifNoticeState.svelte';
  import * as UploadProgress from '@slink/feature/Upload/Progress';
  import * as Picker from '@slink/feature/Upload/Uploader';
  import { Button } from '@slink/ui/components/button';
  import { onMount, untrack } from 'svelte';

  import { goto } from '$app/navigation';
  import { page } from '$app/state';
  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import { Collections } from '@slink/lib/state/entity';
  import { Uploader } from '@slink/lib/state/upload/Uploader.svelte';
  import { use } from '@slink/lib/state/use';

  import type { PageProps } from './$types';

  let props: PageProps = $props();

  let canSignUp = $derived(
    !!props.data.globalSettings?.user?.allowRegistration &&
      !!props.data.globalSettings?.user?.localAuthEnabled,
  );

  const upload = use(Uploader);
  onMount(() => {
    const target = upload.target;
    if (target.kind === 'none') return;
    const url = new URL(page.url.href);
    if (url.searchParams.get('collection') !== target.id) return;
    url.searchParams.delete('collection');
    void goto(url, {
      shallow: true,
      replace: true,
      state: { ...page.state, upload: target.id },
    });
  });

  const exifNotice = use(Exif);
  const collections = use(Collections);

  let share: Shared | null = $state(null);
  let lastSharedCollectionId: string | null = $state(null);

  $effect(() => {
    const collection = upload.collection;

    untrack(() => {
      if (!collection) {
        share = null;
        lastSharedCollectionId = null;
        return;
      }

      if (collection.id === lastSharedCollectionId) {
        return;
      }

      lastSharedCollectionId = collection.id;
      share = Share.createShare({
        fetchShare: () => collections.share(collection.id),
      });
    });
  });
</script>

<svelte:head>
  <title>Upload | Slink</title>
</svelte:head>

<div class="min-h-full">
  <div class="container mx-auto p-6 pt-16">
    <div
      in:fade={{ duration: 500, delay: 100 }}
      class="w-full max-w-2xl mx-auto"
    >
      {#if upload.success}
        <Success
          onUploadAnother={() => upload.reset()}
          isGuestUser={!props.data.user}
          {canSignUp}
        />
      {:else}
        {@const showGuestNotice = !props.data.user}
        {#if showGuestNotice || exifNotice.visible}
          <BannerContainer class="mb-8">
            {#if showGuestNotice}
              <GuestBanner
                allowGuestUploads={props.data.globalSettings?.access
                  ?.allowGuestUploads}
              />
            {/if}

            <ExifBanner />
          </BannerContainer>
        {/if}

        {#if upload.multiple}
          <div class="space-y-3">
            {#if upload.banner}
              <CollectionPrompt
                count={upload.completed}
                created={upload.collection}
                pending={upload.saving}
                {share}
                onCreate={(name) => upload.combine(name)}
                onView={() => upload.open()}
              />
            {/if}
            <UploadProgress.Root items={upload.uploads} class="space-y-6 p-6">
              <UploadProgress.Header>
                <UploadProgress.Title>
                  {#if upload.settled}
                    Complete
                  {:else}
                    Uploading
                  {/if}
                </UploadProgress.Title>
                <UploadProgress.Summary />

                {#snippet actions()}
                  {#if upload.settled && upload.failed > 0}
                    <Button
                      variant="soft-red"
                      size="sm"
                      rounded="full"
                      spacing="relaxed"
                      disabled={upload.saving}
                      onclick={() => upload.retry()}
                    >
                      <Icon icon="ph:arrow-clockwise" class="w-4 h-4" />
                      Retry Failed
                    </Button>
                  {/if}

                  {#if !upload.settled}
                    <Button
                      variant="glass"
                      size="sm"
                      rounded="full"
                      spacing="relaxed"
                      onclick={() => upload.cancel()}
                    >
                      <Icon icon="ph:x" class="w-4 h-4" />
                      Cancel
                    </Button>
                  {:else}
                    <Button
                      variant="glass"
                      size="sm"
                      rounded="full"
                      spacing="relaxed"
                      onclick={() => upload.reset()}
                    >
                      <Icon icon="ph:upload-simple" class="w-4 h-4" />
                      Upload more
                    </Button>
                  {/if}
                {/snippet}
              </UploadProgress.Header>

              <div class="space-y-3" in:fade={{ duration: 400, delay: 100 }}>
                <UploadProgress.Value size="md" animated shimmer>
                  {#snippet caption()}
                    Overall Progress
                  {/snippet}
                </UploadProgress.Value>

                <UploadProgress.Meter />
              </div>

              <UploadProgress.List>
                <UploadProgress.Footer
                  onViewAll={upload.history ? () => upload.view() : undefined}
                />
              </UploadProgress.List>
            </UploadProgress.Root>
          </div>
        {:else if upload.single}
          <UploadProgress.Root
            items={[upload.single]}
            class="flex min-h-64 flex-col items-center justify-center p-6 text-center"
          >
            <div class="absolute top-4 right-4">
              <Button
                variant="glass"
                size="sm"
                rounded="full"
                spacing="relaxed"
                onclick={() => upload.cancel()}
              >
                <Icon icon="ph:x" class="w-4 h-4" />
                Cancel
              </Button>
            </div>

            <UploadProgress.Value size="lg" animated shimmer>
              {#snippet caption()}
                Upload in progress
              {/snippet}
            </UploadProgress.Value>

            <UploadProgress.Meter variant="edge" />
          </UploadProgress.Root>
        {:else}
          <div class="space-y-4">
            {#if upload.target.kind === 'unavailable'}
              <p role="alert">This collection is unavailable.</p>
            {/if}
            <Picker.Root
              disabled={upload.disabled}
              allowMultiple={true}
              allowedMimeTypes={props.data.uploadPolicy.allowedMimeTypes}
              allowedFormats={props.data.uploadPolicy.allowedFormatLabels}
              maxSize={props.data.uploadPolicy.maxSize}
              onchange={(files) => upload.start(files)}
            >
              <Picker.Idle />
            </Picker.Root>

            <Picker.Toolbar
              disabled={upload.disabled}
              processing={upload.pending || upload.multiple}
              selectedTags={upload.tags}
              selectedCollections={upload.collections}
              visibility={props.data.uploadPolicy.defaultVisibility ??
                'private'}
              allowOnlyPublicImages={props.data.uploadPolicy
                .allowOnlyPublicImages}
              onTagsChange={(tags) => (upload.tags = tags)}
              onCollectionsChange={(collections) =>
                (upload.collections = collections)}
            />
          </div>
        {/if}
      {/if}
    </div>
  </div>
</div>
