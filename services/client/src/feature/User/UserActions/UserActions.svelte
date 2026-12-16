<script lang="ts">
  import { UserDeleteConfirmation } from '@slink/feature/User';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';
  import { onDestroy } from 'svelte';

  import { type User, UserRole } from '#lib/auth/Type/User.js';
  import { UserStatus as UserStatusEnum } from '#lib/auth/Type/User.js';
  import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';
  import Icon from '@iconify/svelte';

  import { Users } from '@slink/lib/state/entity';
  import { use } from '@slink/lib/state/use';

  interface Props {
    user: User;
    loggedInUser?: User | null;
  }

  let { user, loggedInUser }: Props = $props();

  const store = use(Users);

  let dropdownRef: { close: () => void } | null = $state(null);
  let showDeleteConfirmation = $state(false);

  let statusToChange: UserStatusEnum | null = $state(null);
  let isAdmin = $derived(user.roles?.includes(UserRole.Admin));
  let isCurrentUser = $derived(user.id === loggedInUser?.id);

  const target = $derived(user.id);
  $effect(() => {
    target;
    statusToChange = null;
    showDeleteConfirmation = false;
  });

  const closeDropdown = () => {
    showDeleteConfirmation = false;
    dropdownRef?.close();
  };
  let live = true;
  onDestroy(() => {
    live = false;
  });
  const pending = $derived(store.pending(user.id));
  const present = async (id: string, command: Promise<unknown>) => {
    try {
      await command;
      if (!live || user.id !== id || !store.active) return;
      statusToChange = null;
      closeDropdown();
    } catch (cause) {
      if (!live || user.id !== id || !store.active) return;
      statusToChange = null;
      closeDropdown();
      printErrorsAsToastMessage(cause instanceof Error ? cause : undefined);
    }
  };
  const handleUserDeletion = () => {
    showDeleteConfirmation = true;
  };
  const cancelUserDeletion = () => {
    showDeleteConfirmation = false;
  };
  const confirmUserDeletion = (purge: boolean) => {
    const id = user.id;
    return present(id, store.erase(id, purge));
  };
  const changeUserStatus = (value: UserStatusEnum) => {
    const id = user.id;
    statusToChange = value;
    return present(id, store.status(id, value));
  };
  const grantRole = (role: UserRole) => {
    const id = user.id;
    return present(id, store.role(id, role, true));
  };
  const revokeRole = (role: UserRole) => {
    const id = user.id;
    return present(id, store.role(id, role, false));
  };
</script>

{#if !isCurrentUser}
  <div class="flex items-center justify-end">
    <ActionsMenu bind:this={dropdownRef} tone="surface" label="Actions">
      {#if !showDeleteConfirmation}
        <DropdownSimpleGroup>
          {#if user.status === UserStatusEnum.Active}
            <DropdownSimpleItem
              on={{
                click: () => changeUserStatus(UserStatusEnum.Suspended),
              }}
              closeOnSelect={false}
              loading={pending && statusToChange === UserStatusEnum.Suspended}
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
              loading={pending && statusToChange === UserStatusEnum.Active}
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
              on={{ click: () => grantRole(UserRole.Admin) }}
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
              on={{ click: () => revokeRole(UserRole.Admin) }}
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
        {#if !showDeleteConfirmation}
          <DropdownSimpleItem
            danger={true}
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
            onConfirm={confirmUserDeletion}
            onCancel={cancelUserDeletion}
          />
        {/if}
      </DropdownSimpleGroup>
    </ActionsMenu>
  </div>
{/if}
