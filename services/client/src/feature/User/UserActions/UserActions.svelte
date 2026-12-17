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

  import { use } from '@slink/lib/state';
  import { Users } from '@slink/lib/state/entity';

  interface Props {
    user: User;
    loggedInUser?: User | null;
  }

  let { user, loggedInUser }: Props = $props();

  const item = use(Users).item(() => user.id);

  let menu = $state<{
    id: string;
    confirming: boolean;
    status?: UserStatusEnum;
  } | null>(null);
  const active = $derived(menu?.id === user.id ? menu : null);
  let isAdmin = $derived(user.roles?.includes(UserRole.Admin));
  let isCurrentUser = $derived(user.id === loggedInUser?.id);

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
  const changeUserStatus = (value: UserStatusEnum) => {
    if (active) active.status = value;
    if (value === UserStatusEnum.Active) return present(item.activate());
    return present(item.suspend());
  };
</script>

{#if !isCurrentUser}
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
              on={{
                click: () => changeUserStatus(UserStatusEnum.Suspended),
              }}
              closeOnSelect={false}
              loading={pending && active?.status === UserStatusEnum.Suspended}
            >
              {#snippet icon()}
                <Icon icon="heroicons:no-symbol" class="h-4 w-4" />
              {/snippet}
              <span>Suspend</span>
            </DropdownSimpleItem>
          {:else}
            <DropdownSimpleItem
              on={{
                click: () => changeUserStatus(UserStatusEnum.Active),
              }}
              closeOnSelect={false}
              loading={pending && active?.status === UserStatusEnum.Active}
            >
              {#snippet icon()}
                <Icon icon="heroicons:check-circle" class="h-4 w-4" />
              {/snippet}
              <span>Activate</span>
            </DropdownSimpleItem>
          {/if}
        </DropdownSimpleGroup>

        <DropdownSimpleGroup>
          {#if !isAdmin}
            <DropdownSimpleItem
              on={{ click: () => present(item.grant(UserRole.Admin)) }}
              closeOnSelect={false}
              loading={pending}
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
              loading={pending}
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
