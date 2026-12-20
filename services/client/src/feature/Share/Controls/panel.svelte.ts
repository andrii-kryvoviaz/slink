export type View = 'list' | 'expiration' | 'password' | 'unpublish';

export interface Input {
  readonly unpublishable: boolean;
  close(): void;
}

export class Panel {
  private readonly _input: Input;

  view = $state<View>('list');

  constructor(input: Input) {
    this._input = input;
  }

  get unpublishable(): boolean {
    return this._input.unpublishable;
  }

  show = (view: View): void => {
    this.view = view;
  };

  back = (): void => {
    this.view = 'list';
  };

  close = (): void => {
    this.back();
    this._input.close();
  };
}
