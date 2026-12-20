<script lang="ts">
  import { UserDeleteConfirmation } from '@slink/feature/User';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';

  import { type User, UserRole } from '#lib/auth/Type/User.js';
  import { UserStatus as UserStatusEnum } from '#lib/auth/Type/User.js';
  import Icon from '@iconify/svelte';

  import { account } from '@slink/lib/auth/account.svelte';
  import { isAdmin } from '@slink/lib/auth/utils';
  import { use } from '@slink/lib/state';
  import { Users } from '@slink/lib/state/entity';

  interface Props {
    user: User;
  }

  let { user }: Props = $props();

  const item = use(Users).item(() => user.id);

  let menu = $state<{ id: string; confirming: boolean } | null>(null);
  const active = $derived(menu?.id === user.id ? menu : null);
  const admin = $derived(isAdmin(user));
  const self = $derived(account.is(user.id));

  function change(next: boolean) {
    if (!next) menu = null;
    else if (!active) menu = { id: user.id, confirming: false };
  }

  const pending = $derived(item.pending);
  const present = async (command: Promise<boolean>) => {
    const opening = active;
    if (!(await command) || !opening || active !== opening) return;
    change(false);
  };
  const handleUserDeletion = () => {
    if (active) active.confirming = true;
  };
  const cancelUserDeletion = () => {
    if (active) active.confirming = false;
  };
</script>

{#if !self}
  <div class="flex items-center justify-end">
    <ActionsMenu
      bind:open={() => active !== null, change}
      tone="surface"
      label="Actions"
    >
      {#if !active?.confirming}
        <DropdownSimpleGroup>
          {#if user.status === UserStatusEnum.Active}
            <DropdownSimpleItem
              on={{ click: () => present(item.suspend()) }}
              closeOnSelect={false}
              loading={item.suspend.pending}
            >
              {#snippet icon()}
                <Icon icon="heroicons:no-symbol" class="h-4 w-4" />
              {/snippet}
              <span>Suspend</span>
            </DropdownSimpleItem>
          {:else}
            <DropdownSimpleItem
              on={{ click: () => present(item.activate()) }}
              closeOnSelect={false}
              loading={item.activate.pending}
            >
              {#snippet icon()}
                <Icon icon="heroicons:check-circle" class="h-4 w-4" />
              {/snippet}
              <span>Activate</span>
            </DropdownSimpleItem>
          {/if}
        </DropdownSimpleGroup>

        <DropdownSimpleGroup>
          {#if !admin}
            <DropdownSimpleItem
              on={{ click: () => present(item.grant(UserRole.Admin)) }}
              closeOnSelect={false}
              loading={item.grant.pending}
            >
              {#snippet icon()}
                <Icon icon="heroicons:key" class="h-4 w-4" />
              {/snippet}
              <span>Make Admin</span>
            </DropdownSimpleItem>
          {:else}
            <DropdownSimpleItem
              on={{ click: () => present(item.revoke(UserRole.Admin)) }}
              closeOnSelect={false}
              loading={item.revoke.pending}
            >
              {#snippet icon()}
                <Icon icon="heroicons:lock-closed" class="h-4 w-4" />
              {/snippet}
              <span>Remove Admin</span>
            </DropdownSimpleItem>
          {/if}
        </DropdownSimpleGroup>
      {/if}

      <DropdownSimpleGroup>
        {#if !active?.confirming}
          <DropdownSimpleItem
            danger={true}
            disabled={pending}
            on={{ click: handleUserDeletion }}
            closeOnSelect={false}
          >
            {#snippet icon()}
              <Icon icon="heroicons:trash" class="h-4 w-4" />
            {/snippet}
            <span>Delete</span>
          </DropdownSimpleItem>
        {:else}
          <UserDeleteConfirmation
            {user}
            loading={pending}
            onConfirm={item.remove}
            onCancel={cancelUserDeletion}
          />
        {/if}
      </DropdownSimpleGroup>
    </ActionsMenu>
  </div>
{/if}
