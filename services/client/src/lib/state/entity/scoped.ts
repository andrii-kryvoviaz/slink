import { navigate } from '@slink/lib/state';
import { Store } from '@slink/lib/state/entity/store.svelte';
import { writer } from '@slink/lib/state/entity/writer.svelte';

export class Scoped<Value extends object> extends Store<Value> {
  readonly commands = writer(this);

  constructor(project?: (value: Value) => Value) {
    super(project);
    navigate(() => this.navigate());
  }

  get active() {
    return this.commands.active;
  }

  pending(id: string) {
    return super.pending(id) || this.commands.pending(id);
  }
}
