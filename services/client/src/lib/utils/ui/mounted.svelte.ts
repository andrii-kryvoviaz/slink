import { onMount } from 'svelte';

export class Mounted {
  current = $state(false);

  constructor() {
    onMount(() => {
      this.current = true;
    });
  }
}
