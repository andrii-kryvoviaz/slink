<script lang="ts">
  import type { Snippet } from 'svelte';

  import { useSettingsPage } from '@slink/lib/state/SettingsPage.svelte';

  import type { LayoutData } from './$types';

  let { data, children }: { data: LayoutData; children: Snippet } = $props();

  useSettingsPage(data.adminSettings);
</script>

{@render children()}
