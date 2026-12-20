<script lang="ts">
  import { UserCard } from '@slink/feature/User';

  import { fly } from 'svelte/transition';

  import type { UserListingItem } from '@slink/api/Response';

  interface Props {
    users: UserListingItem[];
  }

  let { users }: Props = $props();
</script>

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 auto-rows-fr">
  {#each users as user (user.id)}
    <div
      class="h-full"
      in:fly={{
        y: 20,
        duration: 300,
        delay: Math.min(users.indexOf(user) * 30, 300),
      }}
    >
      <UserCard {user} />
    </div>
  {/each}
</div>
