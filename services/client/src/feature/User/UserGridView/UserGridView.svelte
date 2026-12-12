<script lang="ts">
  import { UserCard } from '@slink/feature/User';

  import type { User } from '#lib/auth/Type/User.js';
  import { fly } from 'svelte/transition';

  import type { UserListingItem } from '@slink/api/Response';

  interface Props {
    users: UserListingItem[];
    loggedInUser: User | null;
  }

  let { users, loggedInUser }: Props = $props();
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
      <UserCard {user} {loggedInUser} />
    </div>
  {/each}
</div>
