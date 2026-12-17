<script lang="ts">
  import { PasswordStrength, PasswordToggle } from '@slink/feature/Auth';
  import {
    Banner,
    BannerAction,
    BannerContainer,
    BannerContent,
    BannerIcon,
    BrandLogo,
  } from '@slink/feature/Layout';
  import { Button } from '@slink/ui/components/button';
  import { Input } from '@slink/ui/components/input';
  import { untrack } from 'svelte';

  import { enhance } from '$app/forms';
  import Icon from '@iconify/svelte';
  import { fade, fly } from 'svelte/transition';

  import { customization } from '@slink/lib/settings';
  import { action } from '@slink/lib/utils/form/action.svelte';

  import { toast } from '@slink/utils/ui/toast-sonner.svelte';

  import type { ActionData, PageData } from './$types';

  interface Props {
    form: ActionData;
    data: PageData;
  }

  let { form, data }: Props = $props();

  let passwordValue = $state('');
  let usernameValue = $state(untrack(() => form?.username ?? ''));
  let emailValue = $state(untrack(() => form?.email ?? ''));
  let showPassword = $state(false);
  let showConfirmPassword = $state(false);

  const submission = action({
    initial: () => form,
    failure: (data) => {
      const errors = data.errors;
      if (
        typeof errors === 'object' &&
        errors !== null &&
        'message' in errors &&
        typeof errors.message === 'string'
      ) {
        toast.error(errors.message);
      }
    },
  });
</script>

<svelte:head>
  <title>Create Account | {customization.siteName}</title>
</svelte:head>

<div
  class="w-full max-w-lg mx-auto px-6 py-8"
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
        Create Account
      </h1>
      <p class="text-foreground-muted text-sm mt-0.5">
        Join {customization.siteName} to start sharing your images
      </p>
    </div>
  </div>

  <div
    class="bg-card/60 dark:bg-card/40 backdrop-blur-sm rounded-2xl border border-border/60 p-6 shadow-sm"
  >
    <form
      class="space-y-5"
      method="POST"
      use:enhance={submission}
      in:fade={{ duration: 400, delay: 200 }}
    >
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <Input
          label="Username"
          name="username"
          type="text"
          autocomplete="username"
          placeholder="Choose a username"
          bind:value={usernameValue}
          error={submission.errors.username}
          variant="modern"
          size="lg"
          rounded="lg"
        >
          {#snippet leftIcon()}
            <Icon icon="ph:at" class="text-ring" />
          {/snippet}
        </Input>

        <Input
          label="Email Address"
          name="email"
          type="email"
          autocomplete="email"
          placeholder="Enter your email"
          bind:value={emailValue}
          error={submission.errors.email}
          variant="modern"
          size="lg"
          rounded="lg"
        >
          {#snippet leftIcon()}
            <Icon icon="ph:envelope-simple" class="text-ring" />
          {/snippet}
        </Input>
      </div>

      <div class="space-y-2">
        <Input
          label="Password"
          name="password"
          type={showPassword ? 'text' : 'password'}
          autocomplete="new-password"
          placeholder="Create a strong password"
          bind:value={passwordValue}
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

        <PasswordStrength password={passwordValue} />
      </div>

      <Input
        label="Confirm Password"
        name="confirm"
        type={showConfirmPassword ? 'text' : 'password'}
        autocomplete="new-password"
        placeholder="Confirm your password"
        error={submission.errors.confirm}
        variant="modern"
        size="lg"
        rounded="lg"
      >
        {#snippet leftIcon()}
          <Icon icon="ph:lock-simple" class="text-ring" />
        {/snippet}
        <PasswordToggle
          visible={showConfirmPassword}
          onclick={() => (showConfirmPassword = !showConfirmPassword)}
        />
      </Input>

      <Button
        variant="cta"
        size="lg"
        class="w-full mt-2 group"
        type="submit"
        loading={submission.pending}
      >
        Create Account
        {#snippet rightIcon()}
          <Icon
            icon="ph:arrow-right"
            class="w-5 h-5 ml-1 transition-transform duration-200 group-hover:translate-x-1"
          />
        {/snippet}
      </Button>
    </form>
  </div>

  <BannerContainer class="mt-6">
    <Banner variant="success">
      {#snippet icon()}
        <BannerIcon variant="success" icon="ph:sign-in" />
      {/snippet}
      {#snippet content()}
        <BannerContent
          title="Already have an account?"
          description="Sign in to access your images"
        />
      {/snippet}
      {#snippet action()}
        <BannerAction variant="success" href={data.gatewayUrl} text="Sign In" />
      {/snippet}
    </Banner>
  </BannerContainer>
</div>
