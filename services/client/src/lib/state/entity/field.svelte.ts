import type { Store } from '@slink/lib/state/entity/store.svelte';
import { type Status, writer } from '@slink/lib/state/entity/writer.svelte';

import type { DeepPartial } from '@slink/utils/object/deepMerge';

export type Field<Value, Input> = {
  readonly value: Value;
  readonly status: Status;
  save(input: Input): Promise<void>;
};

export type Declaration<Fact, Value, Input> = {
  read: (fact: DeepPartial<Fact>) => Value;
  write: (input: Input) => DeepPartial<Fact>;
  send: (id: string, input: Input) => Promise<void>;
};

export function field<Fact extends object, Value, Input>(
  store: Store<Fact>,
  declaration: Declaration<Fact, Value, Input>,
) {
  const commands = writer(store);

  const save = commands.command(
    async ({ id, input }: { id: string; input: Input }) => {
      await declaration.send(id, input);
      return {
        value: undefined,
        changes: [
          { kind: 'patch' as const, id, value: declaration.write(input) },
        ],
      };
    },
  );

  return (id: () => string | null): Field<Value, Input> => ({
    get value() {
      const key = id();
      if (key === null) return declaration.read({});
      return declaration.read(store.edit(key) ?? {});
    },
    get status() {
      const key = id();
      if (key === null) return null;
      return commands.status(key);
    },
    save: async (input) => {
      const key = id();
      if (key === null) throw new Error('Field has no entity.');
      await save({ id: key, input });
    },
  });
}

export class Draft<Value, Input> implements Field<Value, Input> {
  private current: Input;
  readonly status: Status = null;

  constructor(
    initial: Input,
    private readonly read: (input: Input) => Value,
  ) {
    this.current = $state.raw(initial);
  }

  get input(): Input {
    return this.current;
  }

  get value(): Value {
    return this.read(this.current);
  }

  save = async (input: Input): Promise<void> => {
    this.current = input;
  };
}
