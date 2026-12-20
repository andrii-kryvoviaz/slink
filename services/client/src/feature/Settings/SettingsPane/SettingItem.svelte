<script lang="ts" module>
  import { context } from '@slink/lib/state';
  import type { Model } from '@slink/lib/state/SettingsPage.svelte';

  export const Form = context<Pick<Model, 'pending' | 'save'>>({
    pending: false,
    save: async () => true,
  });
</script>

<script lang="ts" generics="T">
  import { Button } from '@slink/ui/components/button';
  import { Tooltip } from '@slink/ui/components/tooltip';
  import type { Snippet } from 'svelte';
  import { type VariantProps, tv } from 'tailwind-variants';

  import {
    formatFileSize,
    sizeMatchingRegex,
  } from '#lib/utils/string/parseFileSize.js';
  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  const settingItem = tv({
    slots: {
      container: 'px-4 py-4 flex-1 min-w-0',
      labelArea: 'min-w-0',
      control: '',
    },
    variants: {
      layout: {
        row: {
          container: 'flex items-center justify-between gap-4 sm:gap-6',
          labelArea: 'flex-1',
          control: 'shrink-0',
        },
        stacked: {
          container: 'flex flex-col items-stretch gap-3',
          labelArea: 'w-full',
          control: 'w-full',
        },
      },
    },
    defaultVariants: {
      layout: 'row',
    },
  });

  interface Props extends VariantProps<typeof settingItem> {
    defaultValue?: T;
    defaultLabel?: string;
    value?: T;
    label?: Snippet;
    hint?: Snippet;
    header?: Snippet;
    footer?: Snippet;
    children?: Snippet;
  }

  let {
    defaultValue,
    defaultLabel,
    value = $bindable(),
    layout,
    label,
    hint,
    header,
    footer,
    children,
  }: Props = $props();

  const { container, labelArea, control } = $derived(settingItem({ layout }));

  const settings = use(Form);
  let showConfirm = $state(false);

  const formatValue = (value: T | undefined) => {
    if (typeof value === 'boolean') {
      return value ? 'Enabled' : 'Disabled';
    }

    if (typeof value === 'string' && value.match(sizeMatchingRegex)) {
      return formatFileSize(value) ?? value;
    }

    return value;
  };

  const confirmReset = async () => {
    const next = defaultValue;
    if (next === undefined || settings.pending) return;
    const previous = value;
    value = next;
    if (await settings.save()) {
      showConfirm = false;
    } else if (Object.is(value, next)) {
      value = previous;
    }
  };

  const cancelReset = () => {
    showConfirm = false;
  };

  let displayValue = $derived(defaultLabel ?? formatValue(defaultValue));
  let shouldShowResetButton = $derived(
    displayValue && value !== undefined && value !== defaultValue,
  );
</script>

<div
  class="relative flex flex-col hover:bg-muted/50 dark:hover:bg-muted/30 transition-colors duration-150 overflow-hidden"
>
  {#if header}
    {@render header?.()}
  {/if}

  <div class={container()}>
    <div class={labelArea()}>
      {#if label}
        <div class="flex items-center gap-2">
          <h3 class="text-sm font-medium text-foreground">
            {@render label?.()}
          </h3>

          <div
            class="flex items-center w-5 h-5 transition-opacity duration-150"
            class:opacity-0={!shouldShowResetButton || showConfirm}
            class:pointer-events-none={!shouldShowResetButton || showConfirm}
          >
            <Tooltip side="top" size="xs">
              {#snippet trigger()}
                <button
                  type="button"
                  onclick={() => (showConfirm = true)}
                  class="inline-flex items-center justify-center w-5 h-5 rounded text-foreground-subtle hover:text-foreground-soft hover:bg-hover transition-colors duration-150"
                  aria-label="Reset to default value"
                >
                  <Icon icon="lucide:rotate-ccw" class="w-3 h-3" />
                </button>
              {/snippet}
              Reset to {displayValue}
            </Tooltip>
          </div>
        </div>

        {#if hint}
          <p class="text-xs text-foreground-muted mt-0.5">
            {@render hint?.()}
          </p>
        {/if}
      {/if}
    </div>

    <div class={control()}>
      {#if children}
        {@render children()}
      {/if}
    </div>
  </div>

  {#if footer}
    {@render footer?.()}
  {/if}

  {#if showConfirm}
    <div
      class="absolute inset-0 flex items-center justify-between gap-3 px-4 bg-card animate-in fade-in duration-100 z-10"
    >
      <div class="flex items-center gap-2 text-sm text-foreground-muted">
        <Icon icon="lucide:rotate-ccw" class="w-4 h-4 text-foreground-subtle" />
        <span>
          Reset to <span class="font-medium text-foreground">
            {displayValue}
          </span>
        </span>
      </div>
      <div class="flex items-center gap-2">
        <Button
          variant="ghost"
          size="xs"
          rounded="lg"
          onclick={cancelReset}
          disabled={settings?.pending}
        >
          Cancel
        </Button>
        <Button
          variant="soft-green"
          size="xs"
          rounded="lg"
          onclick={confirmReset}
          loading={settings?.pending}
        >
          <Icon icon="lucide:check" class="w-3.5 h-3.5 mr-1" />
          Confirm
        </Button>
      </div>
    </div>
  {/if}
</div>
