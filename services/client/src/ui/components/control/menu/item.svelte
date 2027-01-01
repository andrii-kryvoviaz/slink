<script lang="ts">
  import { DropdownSimpleItem } from '@slink/ui/components/dropdown-simple';

  import { use } from '@slink/lib/state';

  import { Current, type Face, type Tone } from '../surface';

  const danger: Record<Tone, boolean> = {
    default: false,
    primary: false,
    danger: true,
  };

  let { label, attributes, children }: Face = $props();

  const item = use(Current);
</script>

<DropdownSimpleItem
  href={attributes.href}
  download={attributes.download}
  danger={danger[item.tone]}
  loading={item.pending}
  disabled={attributes.disabled}
  onclick={attributes.onclick}
  icon={children}
>
  <span>{label}</span>
</DropdownSimpleItem>
