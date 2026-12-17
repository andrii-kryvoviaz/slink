<script lang="ts">
  import { Loader } from '@slink/feature/Layout';
  import { SettingItem } from '@slink/feature/Settings';
  import { Notice, Subtitle, Title } from '@slink/feature/Text';
  import { UserAvatar } from '@slink/feature/User';
  import { Button } from '@slink/ui/components/button';
  import { Input } from '@slink/ui/components/input';

  import { enhance } from '$app/forms';
  import { fade } from 'svelte/transition';

  import { use } from '@slink/lib/state';
  import {
    Profile,
    Input as ProfileInput,
  } from '@slink/lib/state/Profile.svelte';

  import type { ActionData, PageServerData } from './$types';

  interface Props {
    data: PageServerData;
    form: ActionData;
  }

  let { data, form }: Props = $props();

  let user = $derived(data.user);
  use.provide(ProfileInput, {
    get form() {
      return form;
    },
  });
  const profile = use(Profile);
  const localAuthEnabled = $derived(
    data.globalSettings?.user?.localAuthEnabled !== false,
  );
</script>

<svelte:head>
  <title>{user.displayName} | Slink</title>
</svelte:head>

<div
  class="flex flex-col w-full max-w-2xl px-6 py-8"
  in:fade={{ duration: 150 }}
>
  <header class="mb-8">
    <Title size="sm">Profile Settings</Title>
    <Subtitle>Manage your account information and security settings</Subtitle>
  </header>

  <div class="space-y-8">
    <section class="space-y-1">
      <div class="flex items-center justify-between gap-4 pb-3">
        <h2
          class="text-sm font-medium text-foreground-muted uppercase tracking-wider"
        >
          Profile Information
        </h2>
      </div>

      {#if profile.update.message}
        <Notice variant="error" class="mb-3">
          {profile.update.message}
        </Notice>
      {/if}

      <div
        class="divide-y divide-muted rounded-xl bg-muted-soft/50 dark:bg-muted-soft/30 border border-muted overflow-hidden"
      >
        <div class="flex items-center gap-4 px-4 py-4">
          <UserAvatar size="lg" {user} />
          <div class="flex-1 min-w-0">
            <p class="text-sm font-medium text-foreground truncate">
              {user.username ?? user.displayName}
            </p>
            <p class="text-xs text-foreground-muted truncate">
              {user.email}
            </p>
          </div>
        </div>

        <form
          id="profile-form"
          action="?/updateProfile"
          method="POST"
          use:enhance={profile.update}
        >
          <SettingItem>
            {#snippet label()}
              Display Name
            {/snippet}
            {#snippet hint()}
              This is how your name will appear across the platform
            {/snippet}
            <Input
              name="display_name"
              error={profile.update.errors.display_name}
              value={form?.displayName ?? user.displayName}
              class="w-full max-w-md"
            />
          </SettingItem>
        </form>
      </div>

      <div class="flex items-center justify-end gap-3 pt-4">
        {#if profile.update.pending}
          <div class="flex items-center gap-2 text-sm text-foreground-muted">
            <Loader variant="minimal" size="xs" />
            <span>Saving...</span>
          </div>
        {/if}

        <Button
          type="submit"
          form="profile-form"
          variant="soft-blue"
          rounded="full"
          size="sm"
          disabled={profile.update.pending}
        >
          Save Changes
        </Button>
      </div>
    </section>

    {#if localAuthEnabled}
      <section class="space-y-1">
        <div class="flex items-center justify-between gap-4 pb-3">
          <h2
            class="text-sm font-medium text-foreground-muted uppercase tracking-wider"
          >
            Security
          </h2>
        </div>

        {#if profile.changePassword.message}
          <Notice variant="error" class="mb-3">
            {profile.changePassword.message}
          </Notice>
        {/if}

        <div
          class="divide-y divide-muted rounded-xl bg-muted-soft/50 dark:bg-muted-soft/30 border border-muted overflow-hidden"
        >
          <form
            id="password-form"
            action="?/changePassword"
            method="POST"
            use:enhance={profile.changePassword}
          >
            <SettingItem>
              {#snippet label()}
                Current Password
              {/snippet}
              {#snippet hint()}
                Enter your current password to verify your identity
              {/snippet}
              <Input
                name="old_password"
                type="password"
                placeholder="Current password"
                error={profile.changePassword.errors.old_password}
                class="w-full max-w-md"
              />
            </SettingItem>

            <SettingItem>
              {#snippet label()}
                New Password
              {/snippet}
              {#snippet hint()}
                Choose a new password
              {/snippet}
              <Input
                name="password"
                type="password"
                placeholder="New password"
                error={profile.changePassword.errors.password}
                class="w-full max-w-md"
              />
            </SettingItem>

            <SettingItem>
              {#snippet label()}
                Confirm Password
              {/snippet}
              {#snippet hint()}
                Re-enter your new password
              {/snippet}
              <Input
                name="confirm"
                type="password"
                placeholder="Confirm password"
                error={profile.changePassword.errors.confirm}
                class="w-full max-w-md"
              />
            </SettingItem>
          </form>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4">
          {#if profile.changePassword.pending}
            <div class="flex items-center gap-2 text-sm text-foreground-muted">
              <Loader variant="minimal" size="xs" />
              <span>Updating...</span>
            </div>
          {/if}

          <Button
            type="submit"
            form="password-form"
            variant="soft-blue"
            rounded="full"
            size="sm"
            disabled={profile.changePassword.pending}
          >
            Update Password
          </Button>
        </div>
      </section>
    {/if}
  </div>
</div>
