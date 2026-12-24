<script lang="ts">
  import { PasswordToggle } from '@slink/feature/Auth';
  import { BrandLogo, Title } from '@slink/feature/Layout';
  import { Notice } from '@slink/feature/Text';
  import { Button } from '@slink/ui/components/button';
  import { Input } from '@slink/ui/components/input';

  import { enhance } from '$app/forms';
  import Icon from '@iconify/svelte';
  import { fly } from 'svelte/transition';

  import { action } from '@slink/lib/utils/form/action.svelte';

  import type { ActionData, PageData } from './$types';

  interface Props {
    data: PageData;
    form: ActionData;
  }

  let { data, form }: Props = $props();

  let showPassword = $state(false);
  const submission = action({ initial: () => form });
</script>

<Title name="Link your account" />

<div
  class="w-full max-w-md mx-auto px-6 py-8"
  in:fly={{ y: 20, duration: 500, delay: 100 }}
>
  <div class="flex items-center justify-start gap-4 mb-8">
    <div
      class="w-12 h-12 rounded-xl bg-linear-to-br from-foreground-solid/10 to-foreground-solid/5 border border-foreground-solid/10 flex items-center justify-center shadow-sm"
    >
      <BrandLogo class="h-6 w-6" />
    </div>
    <div class="text-left">
      <h1 class="text-2xl font-semibold text-foreground tracking-tight">
        Link your account
      </h1>
      <p class="text-foreground-muted text-sm mt-0.5 wrap-anywhere">
        An account with the email {data.email} already exists
      </p>
    </div>
  </div>

  <div
    class="bg-card/60 dark:bg-card/40 backdrop-blur-sm rounded-2xl border border-border/60 p-6 shadow-sm"
  >
    {#if submission.message}
      <Notice variant="error" class="mb-5">{submission.message}</Notice>
    {/if}

    <form
      class="space-y-5"
      method="POST"
      action="?/password"
      use:enhance={submission}
    >
      <div class="space-y-2 text-sm text-foreground-muted">
        <p>
          Enter the password of that account to link it to your SSO sign-in. You
          only do this once.
        </p>
        <p>If you don't know it, ask an administrator to reset it.</p>
      </div>

      <Input
        id="password"
        label="Password"
        name="password"
        type={showPassword ? 'text' : 'password'}
        autocomplete="current-password"
        placeholder="Enter your password"
        error={submission.errors.password}
        variant="modern"
        size="lg"
        rounded="lg"
      >
        {#snippet leftIcon()}
          <Icon icon="ph:lock-simple" class="text-ring" />
        {/snippet}
        <PasswordToggle
          visible={showPassword}
          onclick={() => (showPassword = !showPassword)}
        />
      </Input>

      <Button
        variant="cta"
        size="lg"
        class="w-full"
        type="submit"
        loading={submission.pending}
      >
        Link and continue
      </Button>
    </form>
  </div>

  <form method="POST" action="?/cancel" class="mt-6" use:enhance>
    <Button variant="link" size="sm" class="w-full" type="submit">
      Cancel and go back to sign in
    </Button>
  </form>
</div>
