<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { Notice } from '@slink/feature/Text';
  import { Select } from '@slink/ui/components';
  import { NumberInput } from '@slink/ui/components/input';
  import { Switch } from '@slink/ui/components/switch';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  const model = use(Settings).user;
</script>

<SettingsPane {model}>
  {#snippet title()}
    User Management
  {/snippet}
  {#snippet description()}
    Control user registration, authentication, and security requirements
  {/snippet}

  {#snippet children(errors)}
    <SettingItem
      defaultValue={model.defaults?.localAuthEnabled}
      bind:value={model.value.localAuthEnabled}
    >
      {#snippet label()}
        Local Authentication
      {/snippet}
      {#snippet hint()}
        Allow sign-in with email and password. Turning it off leaves sign-in to
        SSO providers only
      {/snippet}
      <Switch
        name="localAuthEnabled"
        bind:checked={model.value.localAuthEnabled}
      />

      {#snippet footer()}
        {#if errors['localAuthEnabled']}
          <Notice variant="error" appearance="subtle" size="sm" class="px-4">
            {errors['localAuthEnabled']}
          </Notice>
        {/if}
      {/snippet}
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.allowRegistration}
      bind:value={model.value.allowRegistration}
    >
      {#snippet label()}
        User Registration
      {/snippet}
      {#snippet hint()}
        Allow new users to create accounts
      {/snippet}
      <Switch
        name="allowRegistration"
        bind:checked={model.value.allowRegistration}
      />
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.approvalRequired}
      bind:value={model.value.approvalRequired}
    >
      {#snippet label()}
        Require Admin Approval
      {/snippet}
      {#snippet hint()}
        New users must be approved before accessing the app
      {/snippet}
      <Switch
        name="approvalRequired"
        bind:checked={model.value.approvalRequired}
      />
    </SettingItem>

    {#if model.value.allowRegistration}
      <SettingItem
        defaultValue={model.defaults?.password.minLength}
        bind:value={model.value.password.minLength}
      >
        {#snippet label()}
          Minimum Password Length
        {/snippet}
        {#snippet hint()}
          Minimum characters required
        {/snippet}
        <NumberInput
          name="passwordLength"
          min={6}
          bind:value={model.value.password.minLength}
          error={errors['password.minLength']}
          variant="input"
          size="md"
        />
      </SettingItem>

      <SettingItem
        defaultValue={model.defaults?.password.requirements}
        bind:value={model.value.password.requirements}
      >
        {#snippet label()}
          Password Requirements
        {/snippet}
        {#snippet hint()}
          Required character types
        {/snippet}
        <Select
          type="bitmask"
          class="w-full max-w-md"
          items={[
            { value: '1', label: 'Numbers (0-9)', icon: 'ph:number-nine-thin' },
            {
              value: '2',
              label: 'Lowercase (a-z)',
              icon: 'material-symbols-light:lowercase-rounded',
            },
            {
              value: '4',
              label: 'Uppercase (A-Z)',
              icon: 'material-symbols-light:uppercase-rounded',
            },
            {
              value: '8',
              label: 'Special (!@#$)',
              icon: 'material-symbols-light:asterisk-rounded',
            },
          ]}
          bind:value={model.value.password.requirements}
        />
      </SettingItem>
    {/if}
  {/snippet}
</SettingsPane>
