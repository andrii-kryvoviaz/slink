import { ApiClient } from '@slink/api';

import { SvelteMap } from 'svelte/reactivity';

import type { Tag } from '@slink/api/Resources/TagResource';

type Branch =
  { phase: 'pending' } | { phase: 'ready'; items: Tag[]; expanded: boolean };

export class Tree {
  private readonly branches = new SvelteMap<string, Branch>();

  constructor(private readonly failed: (error: unknown) => void) {}

  expanded(id: string) {
    const branch = this.branches.get(id);
    return branch?.phase === 'ready' && branch.expanded;
  }

  loading(id: string) {
    return this.branches.get(id)?.phase === 'pending';
  }

  children(id: string) {
    const branch = this.branches.get(id);
    return branch?.phase === 'ready' ? branch.items : [];
  }

  async toggle(id: string) {
    const branch = this.branches.get(id);
    if (branch?.phase === 'pending') return;
    if (branch) {
      this.branches.set(id, { ...branch, expanded: !branch.expanded });
      return;
    }

    const request = { phase: 'pending' } as const;
    this.branches.set(id, request);
    try {
      const { data } = await ApiClient.tag.getList({
        parentId: id,
        includeChildren: false,
      });
      if (this.branches.get(id) === request) {
        this.branches.set(id, { phase: 'ready', items: data, expanded: true });
      }
    } catch (error) {
      if (this.branches.get(id) !== request) return;
      this.branches.delete(id);
      this.failed(error);
    }
  }

  find(id: string) {
    for (const [parent] of this.branches) {
      const match = this.children(parent).find((child) => child.id === id);
      if (match) return match;
    }
  }

  clear = () => this.branches.clear();
}
