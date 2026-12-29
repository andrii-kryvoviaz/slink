<script lang="ts">
  import {
    DemoNotice,
    ModeSwitch,
    ModeSwitchHoverCard,
  } from '@slink/feature/Layout';
  import { AppFooter } from '@slink/feature/Layout/Footer';
  import { Navbar } from '@slink/feature/Navigation';
  import AppSidebar from '@slink/feature/Navigation/Sidebar/AppSidebar.svelte';
  import { ScrollArea } from '@slink/ui/components/scroll-area/index.js';
  import { Separator } from '@slink/ui/components/separator/index.js';
  import * as Sidebar from '@slink/ui/components/sidebar/index.js';
  import { Toaster } from '@slink/ui/components/sonner/index.js';
  import { onMount } from 'svelte';

  import '@slink/app.css';

  import { afterNavigate, beforeNavigate } from '$app/navigation';
  import { updated } from '$app/state';

  import { mode } from '@slink/lib/actions/mode';
  import { theme } from '@slink/lib/actions/theme';
  import { account } from '@slink/lib/auth/account.svelte';
  import { customization, features } from '@slink/lib/settings';
  import { StateProvider } from '@slink/lib/state';
  import { Preferences } from '@slink/lib/state/Preferences.svelte';
  import { watch } from '@slink/lib/state/core/watch.svelte';

  import { toast } from '@slink/utils/ui/toast-sonner.svelte';

  import type { LayoutProps } from './$types';

  let scrollAreaRef = $state<HTMLElement | null>(null);

  onMount(() => document.documentElement.toggleAttribute('data-ready', true));

  const moved = (from: URL, to: URL) =>
    from.pathname !== to.pathname || from.search !== to.search;

  beforeNavigate(({ willUnload, to }) => {
    if (updated.current && !willUnload && to?.url) {
      location.href = to.url.href;
    }
  });

  afterNavigate(({ shallow, from, to }) => {
    if (shallow) return;
    if (to?.url.hash) return;
    if (from && to && !moved(from.url, to.url)) return;
    const viewport = scrollAreaRef?.querySelector(
      '[data-slot="scroll-area-viewport"]',
    );
    if (viewport) {
      viewport.scrollTop = 0;
    }
  });

  let { data, children }: LayoutProps = $props();
  $effect(() => data.settings.persist());
  watch(
    () => data.user?.id,
    () => {
      toast.dismiss();
    },
    { lazy: true },
  );
</script>

<svelte:head>
  <title>{customization.siteName}: Image Sharing Service</title>
  <meta name="description" content={customization.siteDescription} />
  <meta name="apple-mobile-web-app-title" content={customization.siteName} />
  {#if customization.logoUrl === '/favicon.svg'}
    <link rel="icon" href="/favicon.png" type="image/png" sizes="768x768" />
    <link rel="icon" href="/favicon.svg" type="image/svg+xml" sizes="any" />
  {:else}
    <link rel="icon" href={customization.logoUrl} />
  {/if}
  <link rel="apple-touch-icon" href={customization.appleTouchIconUrl} />
</svelte:head>

<div
  class="relative flex h-screen"
  use:mode={data.settings.mode}
  use:theme={data.settings.theme}
>
  <Sidebar.Provider bind:open={data.settings.sidebar.expanded}>
    {#if account.signed}
      <AppSidebar
        config={{
          user: account.user,
          groups: data.sidebarGroups,
          showAdmin: account.admin,
          showSystemItems: true,
          showUploadItem: account.signed || features.guestUploads,
        }}
      />
    {/if}
    <Sidebar.Inset class="bg-transparent">
      <header
        class="group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 flex h-16 shrink-0 items-center justify-between gap-2 transition-[width,height] ease-linear border-b border-muted relative"
      >
        {#if account.signed}
          <div class="flex items-center px-4 pr-0 sm:px-4">
            <Sidebar.Trigger />
            <Separator
              orientation="vertical"
              class="mx-2 data-[orientation=vertical]:h-4"
            />
          </div>
        {/if}
        <Navbar
          showLogo={!account.signed}
          showLoginButton={!account.signed}
          showUploadButton={account.signed || features.guestUploads}
        >
          {#snippet modeSwitch()}
            <ModeSwitchHoverCard showPreferencesLink={account.signed}>
              <ModeSwitch
                checked={data.settings.dark}
                variant="default"
                animation="none"
                on={{ change: (mode) => (data.settings.mode = mode) }}
              />
            </ModeSwitchHoverCard>
          {/snippet}
        </Navbar>
      </header>
      {#if features.demo?.enabled}
        <DemoNotice visible={true} />
      {/if}
      <div class="flex flex-1 flex-col min-h-0 relative">
        <ScrollArea
          bind:ref={scrollAreaRef}
          class="flex-1 min-h-0"
          type="scroll"
          orientation="vertical"
        >
          <StateProvider
            slices={{ Preferences }}
            input={{
              Preferences: {
                get value() {
                  return data.userPreferences;
                },
                get settings() {
                  return data.settings;
                },
                get forced() {
                  return features.publicOnly;
                },
              },
            }}
          >
            {@render children?.()}
          </StateProvider>
        </ScrollArea>

        <AppFooter />
      </div>
    </Sidebar.Inset>
  </Sidebar.Provider>

  <Toaster />
</div>
