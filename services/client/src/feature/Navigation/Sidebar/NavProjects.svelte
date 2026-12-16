<script lang="ts">
  import EllipsisIcon from '@lucide/svelte/icons/ellipsis';
  import FolderIcon from '@lucide/svelte/icons/folder';
  import ForwardIcon from '@lucide/svelte/icons/forward';
  import Trash2Icon from '@lucide/svelte/icons/trash-2';
  import * as DropdownMenu from '@slink/ui/components/dropdown-menu/index.js';
  import { Sidebar as Model } from '@slink/ui/components/sidebar/context.svelte.js';
  import * as Sidebar from '@slink/ui/components/sidebar/index.js';
  import type { Component } from 'svelte';

  import { use } from '@slink/lib/state';

  type Props = Record<string, unknown>;

  let {
    projects,
  }: {
    projects: {
      name: string;
      url: string;

      icon: Component;
    }[];
  } = $props();

  const current = use(Model);
</script>

<Sidebar.Group class="group-data-[collapsible=icon]:hidden">
  <Sidebar.GroupLabel>Projects</Sidebar.GroupLabel>
  <Sidebar.Menu>
    {#each projects as item (item.name)}
      <Sidebar.MenuItem>
        <Sidebar.MenuButton>
          {#snippet child({ props }: { props: Props })}
            <a href={item.url} {...props}>
              <item.icon />
              <span>{item.name}</span>
            </a>
          {/snippet}
        </Sidebar.MenuButton>
        <DropdownMenu.Root>
          <DropdownMenu.Trigger>
            {#snippet child({ props })}
              <Sidebar.MenuAction showOnHover {...props}>
                <EllipsisIcon />
                <span class="sr-only">More</span>
              </Sidebar.MenuAction>
            {/snippet}
          </DropdownMenu.Trigger>
          <DropdownMenu.Content
            class="w-48 rounded-lg"
            side={current.isMobile ? 'bottom' : 'right'}
            align={current.isMobile ? 'end' : 'start'}
          >
            <DropdownMenu.Item>
              <FolderIcon class="text-foreground-muted" />
              <span>View Project</span>
            </DropdownMenu.Item>
            <DropdownMenu.Item>
              <ForwardIcon class="text-foreground-muted" />
              <span>Share Project</span>
            </DropdownMenu.Item>
            <DropdownMenu.Separator />
            <DropdownMenu.Item>
              <Trash2Icon class="text-foreground-muted" />
              <span>Delete Project</span>
            </DropdownMenu.Item>
          </DropdownMenu.Content>
        </DropdownMenu.Root>
      </Sidebar.MenuItem>
    {/each}
    <Sidebar.MenuItem>
      <Sidebar.MenuButton class="text-on-sidebar/70">
        <EllipsisIcon class="text-on-sidebar/70" />
        <span>More</span>
      </Sidebar.MenuButton>
    </Sidebar.MenuItem>
  </Sidebar.Menu>
</Sidebar.Group>
