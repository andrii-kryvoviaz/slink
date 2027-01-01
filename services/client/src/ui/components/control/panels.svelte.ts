export interface Place {
  readonly opener: HTMLElement | null;
  readonly anchor: HTMLElement | null;
}

export interface Driver {
  readonly open: boolean;
  ask(): void;
  cancel(): void;
}

export interface Input {
  readonly drivers?: Readonly<Record<string, Driver>>;
}

export class Panels {
  private _name = $state<string | null>(null);
  private _place = $state.raw<Place>();

  constructor(private readonly input: Input) {}

  get used(): boolean {
    return this._place !== undefined;
  }

  get anchor(): HTMLElement | null {
    return this._place?.anchor ?? null;
  }

  shown(name: string): boolean {
    return this.current === name;
  }

  toggle = (name: string, place: Place): void => {
    if (this.shown(name)) {
      this.close();
      return;
    }

    this._place = place;
    this.show(name, true);
  };

  show = (name: string, open: boolean): void => {
    if (!open) {
      if (this.shown(name)) this.close();
      return;
    }

    this.close();

    const driver = this.drivers[name];
    if (driver) {
      driver.ask();
      return;
    }

    this._name = name;
  };

  close = (): void => {
    this._name = null;
    for (const driver of Object.values(this.drivers)) driver.cancel();
  };

  restore = (event: Event): void => {
    event.preventDefault();
    if (this.current) return;

    const opener = this._place?.opener;
    if (opener?.isConnected) {
      opener.focus({ preventScroll: true });
    }
  };

  private get drivers(): Readonly<Record<string, Driver>> {
    return this.input.drivers ?? {};
  }

  private get current(): string | null {
    for (const [name, driver] of Object.entries(this.drivers)) {
      if (driver.open) return name;
    }

    return this._name;
  }
}
