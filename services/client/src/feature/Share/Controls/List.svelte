<script lang="ts">
  import { describe } from '@slink/feature/Share/Expiration';
  import { Share } from '@slink/feature/Share/State/Context';
  import { Copyable } from '@slink/ui/components/copyable';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';
  import { cubicOut } from 'svelte/easing';
  import { fly, scale } from 'svelte/transition';

  import { use } from '@slink/lib/state';

  import { controls } from './Popover.theme';

  interface Props {
    header?: Snippet;
    onOpenExpiration: () => void;
    onOpenPassword: () => void;
    onOpenUnpublish?: () => void;
  }

  let { header, onOpenExpiration, onOpenPassword, onOpenUnpublish }: Props =
    $props();

  const share = use(Share);
  const { expiration, password } = share;
  const description = $derived(describe(expiration.value));
  const list = controls.list();
</script>

<div in:fly|local={{ x: -6, duration: 120 }} class={list.wrap()}>
  {#if header}
    <div class={list.header()}>
      {@render header()}
    </div>
  {/if}

  <Copyable text={share.ensurePublished} delay={1500}>
    {#snippet children({ copied, copy })}
      <button type="button" class={list.item()} onclick={copy}>
        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center">
          {#if copied}
            <span
              in:scale|local={{ duration: 150, easing: cubicOut }}
              class="inline-flex"
            >
              <Icon icon="ph:check" class="h-5 w-5 text-success-strong" />
            </span>
          {:else}
            <span
              in:scale|local={{ duration: 150, easing: cubicOut }}
              class="inline-flex"
            >
              <Icon icon="ph:copy" class={list.icon()} />
            </span>
          {/if}
        </span>
        <div class={list.labels()}>
          <span class={list.label()}>Copy link</span>
          {#if copied}
            <span class={list.sublabel()}>Copied to clipboard</span>
          {:else}
            <span class={list.sublabel()}>Copy the share link</span>
          {/if}
        </div>
      </button>
    {/snippet}
  </Copyable>

  <button type="button" class={list.item()} onclick={onOpenExpiration}>
    <Icon icon="ph:clock" class={list.icon()} />
    <div class={list.labels()}>
      <span class={list.label()}>Expiration</span>
      {#if description === null}
        <span class={list.sublabel()}>Not set</span>
      {:else if description.kind === 'expired'}
        <span class={list.sublabel()}>Expired</span>
      {:else if description.kind === 'today'}
        <span class={list.sublabel()}>Expires today</span>
      {:else}
        <span class={list.sublabel()}>
          Expires {description.phrase}
        </span>
      {/if}
    </div>
    <Icon icon="ph:caret-right" class={list.chevron()} />
  </button>

  <button type="button" class={list.item()} onclick={onOpenPassword}>
    <Icon icon="ph:lock-simple" class={list.icon()} />
    <div class={list.labels()}>
      <span class={list.label()}>Password</span>
      {#if password.value}
        <span class={list.sublabel()}>Protected</span>
      {:else}
        <span class={list.sublabel()}>Require a password to view</span>
      {/if}
    </div>
    <Icon icon="ph:caret-right" class={list.chevron()} />
  </button>

  {#if onOpenUnpublish}
    <div class={list.separator()}></div>
    <button
      type="button"
      class={list.item({ tone: 'danger' })}
      onclick={onOpenUnpublish}
    >
      <Icon icon="ph:eye-slash" class={list.icon({ tone: 'danger' })} />
      <div class={list.labels()}>
        <span class={list.label({ tone: 'danger' })}>Unpublish</span>
        <span class={list.sublabel({ tone: 'danger' })}>
          Stop sharing this link
        </span>
      </div>
      <Icon icon="ph:caret-right" class={list.chevron({ tone: 'danger' })} />
    </button>
  {/if}
</div>
