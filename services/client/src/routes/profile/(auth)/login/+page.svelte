<script lang="ts">
  import { PasswordToggle, SsoProviderButton } from '@slink/feature/Auth';
  import {
    Banner,
    BannerAction,
    BannerContainer,
    BannerContent,
    BannerFooter,
    BannerIcon,
    BrandLogo,
  } from '@slink/feature/Layout';
  import { Notice } from '@slink/feature/Text';
  import { Button } from '@slink/ui/components/button';
  import { Input } from '@slink/ui/components/input';

  import { enhance } from '$app/forms';
  import Icon from '@iconify/svelte';
  import { fade, fly } from 'svelte/transition';

  import { OAuthProviderConfig } from '@slink/lib/auth/oauth';
  import { customization } from '@slink/lib/settings';

  import { withLoadingState } from '@slink/utils/form/withLoadingState';
  import { useWritable } from '@slink/utils/store/contextAwareStore';
  import { toast } from '@slink/utils/ui/toast-sonner.svelte';

  import type { ActionData, PageData } from './$types';

  interface Props {
    form: ActionData;
    data: PageData;
  }

  let { form, data }: Props = $props();

  let isLoading = useWritable('loginFormLoadingState', false);
  let usernameValue = $state('');
  let passwordValue = $state('');

  $effect(() => {
    if (form?.username) {
      usernameValue = form.username;
    }
  });
  let showPassword = $state(false);
  let formElement = $state<HTMLFormElement>();

  let localAuthEnabled = $derived(
    data.globalSettings?.user?.localAuthEnabled !== false,
  );

  let providers = $derived(
    (data.sso?.providers ?? []).map((p) => ({
      ...OAuthProviderConfig.resolve(p.slug),
      name: p.name,
    })),
  );

  let showDemoBanner = $derived(
    localAuthEnabled && data.globalSettings?.demo?.enabled === true,
  );

  let noSignInMethod = $derived(!localAuthEnabled && providers.length === 0);

  function fillDemoCredentials() {
    if (
      data.globalSettings?.demo?.demoUsername &&
      data.globalSettings?.demo?.demoPassword
    ) {
      usernameValue = data.globalSettings.demo.demoUsername;
      passwordValue = data.globalSettings.demo.demoPassword;

      setTimeout(() => {
        formElement?.requestSubmit();
      }, 100);
    }
  }

  $effect(() => {
    if (!form?.errors) return;

    const errors = form.errors as Record<string, unknown>;
    if (errors.credentials && typeof errors.credentials === 'string') {
      toast.error(errors.credentials);
    }
  });
</script>

<svelte:head>
  <title>Sign In | {customization.siteName}</title>
</svelte:head>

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
        Welcome back
      </h1>
      <p class="text-foreground-muted text-sm mt-0.5">
        Sign in to continue to {customization.siteName}
      </p>
    </div>
  </div>

  <div
    class="bg-card/60 dark:bg-card/40 backdrop-blur-sm rounded-2xl border border-border/60 p-6 shadow-sm"
  >
    {#if data.sso?.error}
      <Notice variant="error" class="mb-5">
        {data.sso.error}
      </Notice>
    {/if}

    {#if noSignInMethod}
      <Notice variant="warning">No sign-in method is configured.</Notice>
    {/if}

    {#if localAuthEnabled}
      <form
        bind:this={formElement}
        class="space-y-5"
        method="POST"
        use:enhance={withLoadingState(isLoading)}
        in:fade={{ duration: 400, delay: 200 }}
      >
        <Input
          label="Email or Username"
          name="username"
          type="text"
          autocomplete="username"
          placeholder="Enter your email or username"
          bind:value={usernameValue}
          error={typeof form?.errors === 'object' && 'username' in form.errors
            ? form.errors.username
            : undefined}
          variant="modern"
          size="lg"
          rounded="lg"
        >
          {#snippet leftIcon()}
            <Icon icon="ph:user" class="text-ring" />
          {/snippet}
        </Input>

        <div class="space-y-2">
          <Input
            label="Password"
            name="password"
            type={showPassword ? 'text' : 'password'}
            autocomplete="current-password"
            placeholder="Enter your password"
            bind:value={passwordValue}
            error={typeof form?.errors === 'object' && 'password' in form.errors
              ? form.errors.password
              : undefined}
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
        </div>

        <Button
          variant="cta"
          size="lg"
          class="w-full mt-2 group"
          type="submit"
          loading={$isLoading}
        >
          Sign In
          {#snippet rightIcon()}
            <Icon
              icon="ph:arrow-right"
              class="w-5 h-5 ml-1 transition-transform duration-200 group-hover:translate-x-1"
            />
          {/snippet}
        </Button>
      </form>
    {/if}

    {#if providers.length > 0}
      <div class={localAuthEnabled ? 'mt-5' : ''}>
        {#if localAuthEnabled}
          <div class="relative flex items-center">
            <div class="flex-grow border-t border-border/60"></div>
            <span
              class="mx-4 shrink-0 text-xs text-ring uppercase tracking-wide"
            >
              or continue with
            </span>
            <div class="flex-grow border-t border-border/60"></div>
          </div>
        {/if}

        <div class={['space-y-3', localAuthEnabled && 'mt-4']}>
          {#each providers as provider (provider.slug)}
            <SsoProviderButton {provider} />
          {/each}
        </div>
      </div>
    {/if}
  </div>

  <BannerContainer class="mt-6">
    {#if showDemoBanner}
      <Banner variant="violet">
        {#snippet icon()}
          <BannerIcon variant="violet" icon="ph:flask" />
        {/snippet}
        {#snippet content()}
          <BannerContent
            title="Demo Mode"
            description="Try the application with the test credentials"
          />
        {/snippet}
        {#snippet action()}
          <BannerAction
            variant="violet"
            text="Get In"
            icon="ph:sign-in"
            onclick={fillDemoCredentials}
          />
        {/snippet}
        {#snippet footer()}
          <BannerFooter
            variant="violet"
            icon="ph:cursor-click"
            text="Automatically fills credentials and signs you in"
          />
        {/snippet}
      </Banner>
    {/if}

    {#if localAuthEnabled && data.globalSettings?.user?.allowRegistration}
      <Banner variant="info">
        {#snippet icon()}
          <BannerIcon variant="info" icon="ph:user-plus" />
        {/snippet}
        {#snippet content()}
          <BannerContent
            title="Need an account?"
            description="Create one to start sharing images"
          />
        {/snippet}
        {#snippet action()}
          <BannerAction variant="info" href="/profile/signup" text="Sign Up" />
        {/snippet}
      </Banner>
    {/if}
  </BannerContainer>
</div>
