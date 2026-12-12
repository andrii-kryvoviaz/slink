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

  import { afterNavigate } from '$app/navigation';
  import { page } from '$app/state';

  import { mode } from '@slink/lib/actions/mode';
  import { theme } from '@slink/lib/actions/theme';
  import { isAdmin } from '@slink/lib/auth/utils';
  import { customization } from '@slink/lib/settings';
  import Stores from '@slink/lib/state/entity/Stores.svelte';

  const { settings } = page.data;

  let scrollAreaRef = $state<HTMLElement | null>(null);

  onMount(() => document.documentElement.toggleAttribute('data-ready', true));

  afterNavigate(({ shallow }) => {
    if (shallow) return;
    const viewport = scrollAreaRef?.querySelector(
      '[data-slot="scroll-area-viewport"]',
    );
    if (viewport) {
      viewport.scrollTop = 0;
    }
  });

  let { data, children } = $props();
  let user = $derived(data.user);
  let sidebarGroups = $derived(data.sidebarGroups || []);
  let isDemoMode = $derived(!!data.globalSettings?.demo?.enabled);
  let userIsAdmin = $derived(isAdmin(user));

  let showSidebar = $derived(!!user);

  const roles = $derived(user?.roles.toSorted().join());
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
  use:mode={settings.mode}
  use:theme={settings.theme}
>
  <Sidebar.Provider bind:open={settings.sidebar.expanded}>
    {#if showSidebar}
      <AppSidebar
        config={{
          user: user || undefined,
          groups: sidebarGroups,
          showAdmin: userIsAdmin,
          showSystemItems: true,
          showUploadItem:
            !!user || !!data.globalSettings?.access?.allowGuestUploads,
        }}
      />
    {/if}
    <Sidebar.Inset class="bg-transparent">
      <header
        class="group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 flex h-16 shrink-0 items-center justify-between gap-2 transition-[width,height] ease-linear border-b border-muted relative"
      >
        {#if showSidebar}
          <div class="flex items-center px-4 pr-0 sm:px-4">
            <Sidebar.Trigger />
            <Separator
              orientation="vertical"
              class="mx-2 data-[orientation=vertical]:h-4"
            />
          </div>
        {/if}
        <Navbar
          user={user || undefined}
          showLogo={!showSidebar}
          showLoginButton={!user}
          showUploadButton={!!user ||
            !!data.globalSettings?.access?.allowGuestUploads}
        >
          {#snippet modeSwitch()}
            <ModeSwitchHoverCard showPreferencesLink={!!user}>
              <ModeSwitch
                checked={settings.dark}
                variant="default"
                animation="none"
                on={{ change: (mode) => (settings.mode = mode) }}
              />
            </ModeSwitchHoverCard>
          {/snippet}
        </Navbar>
      </header>
      {#if isDemoMode}
        <DemoNotice visible={true} />
      {/if}
      <div class="flex flex-1 flex-col min-h-0 relative">
        <ScrollArea
          bind:ref={scrollAreaRef}
          class="flex-1 min-h-0"
          type="scroll"
          orientation="vertical"
        >
          {#key user?.id}
            {#key roles}
              <Stores>
                {@render children?.()}
              </Stores>
            {/key}
          {/key}
        </ScrollArea>

        <AppFooter />
      </div>
    </Sidebar.Inset>
  </Sidebar.Provider>

  <Toaster />
</div>
