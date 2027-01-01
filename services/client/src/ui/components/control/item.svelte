<script lang="ts">
  import { mergeProps } from 'bits-ui';
  import type { Snippet } from 'svelte';

  import type { HTMLButtonAttributes } from 'svelte/elements';

  import { use } from '@slink/lib/state';

  import { Panels } from './panels.svelte';
  import {
    type Action,
    type Attributes,
    Current,
    type State,
    Surface,
    type Tone,
  } from './surface';

  interface Props extends Pick<HTMLButtonAttributes, 'id' | 'aria-haspopup'> {
    label: string;
    action?: Action;
    panel?: string;
    tone?: Tone;
    pressed?: boolean;
    done?: boolean;
    disabled?: boolean;
    href?: string;
    download?: string;
    children: Snippet;
  }

  let {
    label,
    action,
    panel,
    tone = 'default',
    pressed,
    done,
    disabled,
    children,
    ...rest
  }: Props = $props();

  const surface = use(Surface);
  const panels = use(Panels);

  const pending = $derived(action?.pending ?? false);
  const blocked = $derived(Boolean(disabled || pending || done));

  const state = use.provide(Current, {
    get tone() {
      return tone;
    },
    get pressed() {
      return pressed;
    },
    get pending() {
      return pending;
    },
    get done() {
      return done ?? false;
    },
  } satisfies State);

  const expanded = $derived.by(() => {
    if (panel) return panels.shown(panel);
  });

  const popup = $derived.by(() => {
    if (expanded === undefined) return {};
    if (expanded) {
      return {
        'aria-haspopup': 'dialog',
        'aria-expanded': true,
        'data-state': 'open',
      };
    }
    return {
      'aria-haspopup': 'dialog',
      'aria-expanded': false,
      'data-state': 'closed',
    };
  });

  const live = $derived.by(() => {
    if (done !== undefined) return 'polite';
  });

  const tooltip = $derived.by(() => {
    if (surface.labelled || rest['aria-haspopup']) return;
    return label;
  });

  const press = (event: Event) => {
    if (blocked) return;

    if (panel) {
      const target = event.currentTarget as HTMLElement;
      panels.toggle(panel, surface.place ?? { opener: target, anchor: target });
      return;
    }

    if (!action) return;

    panels.close();
    if (action() === false) event.preventDefault();
  };

  const attributes = $derived<Attributes>(
    mergeProps(rest, popup, {
      class: surface.item?.(state),
      disabled: blocked,
      onclick: press,
      'aria-label': label,
      'aria-pressed': pressed,
      'aria-live': live,
    }),
  );
</script>

<surface.Item
  {attributes}
  {label}
  {tooltip}
  tooltipProps={{ ...surface.tooltip, disabled: expanded }}
>
  {@render children()}
</surface.Item>
