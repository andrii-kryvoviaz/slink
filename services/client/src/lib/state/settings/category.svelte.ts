import { untrack } from 'svelte';

import { ValidationException } from '@slink/api/Exceptions';

import type {
  GlobalSettings,
  SettingCategory,
  SettingCategoryData,
} from '@slink/lib/settings/Type/GlobalSettings';
import { use } from '@slink/lib/state';
import type { Input } from '@slink/lib/state/settings/input';
import { Save } from '@slink/lib/state/settings/save.svelte';

function copy<Value extends SettingCategoryData>(value: Value): Value;
function copy(value: SettingCategoryData) {
  return $state.snapshot(value);
}

export interface Model {
  readonly pending: boolean;
  readonly errors: Record<string, string>;
  save(): Promise<boolean>;
}

export class Category<Key extends SettingCategory> implements Model {
  private readonly command = use(Save).update;
  readonly value: GlobalSettings[Key];
  private validation = $state<Record<string, string>>({});
  private confirmed = $state.raw<{
    source: GlobalSettings;
    value: GlobalSettings[Key];
  }>();

  constructor(
    protected readonly input: Input,
    private readonly key: Key,
  ) {
    this.value = $state(untrack(() => copy(this.input.saved[key])));
  }
  get defaults() {
    return this.input.defaults[this.key];
  }
  protected get saved(): GlobalSettings[Key] {
    if (this.confirmed?.source === this.input.saved)
      return this.confirmed.value;
    return this.input.saved[this.key];
  }
  get pending() {
    return this.command.has(this.key);
  }
  get errors() {
    return this.validation;
  }
  protected get active() {
    return this.command.active;
  }
  protected snapshot(): GlobalSettings[Key] {
    return copy(this.value);
  }
  protected async write(data: GlobalSettings[Key]): Promise<boolean> {
    if (this.pending) return false;
    this.validation = {};
    try {
      await this.command({ category: this.key, data });
      if (!this.active) return false;
      this.confirmed = { source: this.input.saved, value: data };
      return true;
    } catch (error) {
      if (this.active && error instanceof ValidationException)
        this.validation = error.fields;
      return false;
    }
  }
  save = () => this.write(this.snapshot());
}
