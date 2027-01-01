<script lang="ts">
  import { Title } from '@slink/feature/Layout';
  import { video } from '@slink/feature/Resource/Video/traits';
  import * as Share from '@slink/feature/Share';
  import { VideoPlayer, clip } from '@slink/feature/Video';

  import { routes } from '@slink/utils/url/routes';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();
</script>

<svelte:head>
  {#if data.video}
    <meta property="og:type" content="video.other" />
    <meta property="og:url" content={data.video.page} />
    <meta property="og:title" content={data.video.media.fileName} />
    <meta property="og:description" content={data.video.description} />
    {#if data.video.poster}
      <meta property="og:image" content={data.video.poster} />
      <meta property="og:image:type" content="image/webp" />
      <meta
        property="og:image:width"
        content={String(data.video.media.width)}
      />
      <meta
        property="og:image:height"
        content={String(data.video.media.height)}
      />
    {/if}
    <meta property="og:video" content={data.video.original} />
    <meta property="og:video:type" content={data.video.media.mimeType} />
    <meta property="og:video:width" content={String(data.video.media.width)} />
    <meta
      property="og:video:height"
      content={String(data.video.media.height)}
    />
    <meta
      property="video:duration"
      content={String(Math.floor(data.video.media.duration))}
    />
    <meta name="twitter:card" content="player" />
    <meta name="twitter:player" content={data.video.page} />
    <meta
      name="twitter:player:width"
      content={String(data.video.media.width)}
    />
    <meta
      name="twitter:player:height"
      content={String(data.video.media.height)}
    />
  {/if}
</svelte:head>

{#if data.video}
  {const source = $derived(clip(data.video))}
  <Title name={data.video.media.fileName} />
  <article class="mx-auto flex w-full max-w-4xl flex-col gap-2 px-4 py-8">
    <h1 class="break-all text-2xl font-semibold text-foreground">
      {data.video.media.fileName}
    </h1>
    {#if data.video.description}
      <p class="text-base text-foreground-muted">{data.video.description}</p>
    {/if}
    <VideoPlayer
      {...source}
      poster={{ ...source.poster, src: routes.media.poster(data.video.id) }}
    />
    <div
      class="flex gap-4 text-sm tabular-nums text-foreground-muted"
      data-testid="video-details"
    >
      {#each video.details(data.video) as detail}
        <span>{detail}</span>
      {/each}
    </div>
  </article>
{:else}
  {#key data.shareId}
    <Share.PasswordPrompt shareId={data.shareId} />
  {/key}
{/if}
