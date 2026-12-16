import { navigate } from '@slink/lib/state';
import { Store } from '@slink/lib/state/entity/store.svelte';

export class Scoped<Value extends object> extends Store<Value> {
  constructor(project?: (value: Value) => Value) {
    super(project);
    navigate(() => this.navigate());
  }
}
