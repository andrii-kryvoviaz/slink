<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { Notice } from '@slink/feature/Text';
  import { Select } from '@slink/ui/components';
  import { Input } from '@slink/ui/components/input';
  import { Switch } from '@slink/ui/components/switch';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  const model = use(Settings).storage;
</script>

<SettingsPane {model}>
  {#snippet title()}
    Storage Configuration
  {/snippet}
  {#snippet description()}
    Choose how and where your data is stored
  {/snippet}

  {#snippet children(errors)}
    <SettingItem
      defaultValue={model.defaults?.provider}
      bind:value={model.value.provider}
    >
      {#snippet label()}
        Storage Provider
      {/snippet}
      {#snippet hint()}
        Select your preferred storage backend
      {/snippet}
      <Select
        class="w-full max-w-md"
        type="single"
        items={[
          { value: 'local', label: 'Local Storage' },
          { value: 'smb', label: 'Network Storage (SMB)' },
          { value: 's3', label: 'Amazon S3' },
        ]}
        bind:value={model.value.provider}
      />
    </SettingItem>

    {#if model.value.provider === 'smb'}
      <SettingItem
        defaultValue={model.defaults?.adapter.smb.host}
        bind:value={model.value.adapter.smb.host}
      >
        {#snippet label()}
          Server Host
        {/snippet}
        {#snippet hint()}
          IP address or hostname of your SMB server
        {/snippet}
        <Input
          name="smbHost"
          placeholder="192.168.1.100 or server.local"
          bind:value={model.value.adapter.smb.host}
          error={errors['storage.adapter.smb.host']}
          size="md"
        />
      </SettingItem>

      <SettingItem
        defaultValue={model.defaults?.adapter.smb.share}
        bind:value={model.value.adapter.smb.share}
      >
        {#snippet label()}
          Share Name
        {/snippet}
        {#snippet hint()}
          The name of the shared folder
        {/snippet}
        <Input
          name="smbShare"
          placeholder="uploads"
          bind:value={model.value.adapter.smb.share}
          error={errors['storage.adapter.smb.share']}
          size="md"
        />
      </SettingItem>

      <SettingItem
        defaultValue={model.defaults?.adapter.smb.workgroup}
        bind:value={model.value.adapter.smb.workgroup}
      >
        {#snippet label()}
          Workgroup
        {/snippet}
        {#snippet hint()}
          SMB workgroup name (optional)
        {/snippet}
        <Input
          name="smbWorkgroup"
          placeholder="WORKGROUP"
          bind:value={model.value.adapter.smb.workgroup}
          size="md"
        />
      </SettingItem>

      <SettingItem
        defaultValue={model.defaults?.adapter.smb.username}
        bind:value={model.value.adapter.smb.username}
      >
        {#snippet label()}
          Username
        {/snippet}
        {#snippet hint()}
          Authentication username
        {/snippet}
        <Input
          name="smbUsername"
          bind:value={model.value.adapter.smb.username}
          error={errors['storage.adapter.smb.username']}
          size="md"
        />
      </SettingItem>

      <SettingItem
        defaultValue={model.defaults?.adapter.smb.password}
        bind:value={model.value.adapter.smb.password}
      >
        {#snippet label()}
          Password
        {/snippet}
        {#snippet hint()}
          Authentication password for SMB server
        {/snippet}
        <Input
          type="password"
          name="smbPassword"
          bind:value={model.value.adapter.smb.password}
          error={errors['storage.adapter.smb.password']}
          size="md"
        />
      </SettingItem>
    {/if}

    {#if model.value.provider === 's3'}
      <SettingItem
        defaultValue={model.defaults?.adapter.s3.useCustomProvider}
        bind:value={model.value.adapter.s3.useCustomProvider}
      >
        {#snippet label()}
          Custom S3 Provider
        {/snippet}
        {#snippet hint()}
          Enable for S3-compatible services like MinIO, Cloudflare R2, or
          Wasabi. This unlocks custom endpoint and path-style options.
        {/snippet}
        <Switch
          name="s3UseCustomProvider"
          bind:checked={model.value.adapter.s3.useCustomProvider}
        />
      </SettingItem>

      {#if !model.value.adapter.s3.useCustomProvider}
        <Notice variant="warning" appearance="subtle" size="sm" class="px-4">
          Amazon S3 usage may incur charges.
          <a
            href="https://aws.amazon.com/s3/pricing/"
            target="_blank"
            rel="noopener noreferrer"
            class="underline hover:text-warning-text"
          >
            Review pricing
          </a>
        </Notice>
      {/if}

      {#if model.value.adapter.s3.useCustomProvider}
        <SettingItem
          defaultValue={model.defaults?.adapter.s3.endpoint}
          bind:value={model.value.adapter.s3.endpoint}
        >
          {#snippet label()}
            Custom Endpoint
          {/snippet}
          {#snippet hint()}
            Custom S3 endpoint URL for your provider
          {/snippet}
          <Input
            name="s3Endpoint"
            placeholder="http://localhost:9000"
            bind:value={model.value.adapter.s3.endpoint}
            error={errors['storage.adapter.s3.endpoint']}
            size="md"
          />
        </SettingItem>

        <SettingItem
          defaultValue={model.defaults?.adapter.s3.region}
          bind:value={model.value.adapter.s3.region}
        >
          {#snippet label()}
            Region (Optional)
          {/snippet}
          {#snippet hint()}
            Most S3-compatible providers don't require a region. Leave empty for
            Cloudflare R2 or providers that auto-detect. Use "auto" or a
            specific region if required by your provider.
          {/snippet}
          <Input
            name="s3Region"
            placeholder="auto"
            bind:value={model.value.adapter.s3.region}
            error={errors['storage.adapter.s3.region']}
            size="md"
          />
        </SettingItem>

        <SettingItem
          defaultValue={model.defaults?.adapter.s3.forcePathStyle}
          bind:value={model.value.adapter.s3.forcePathStyle}
        >
          {#snippet label()}
            Force Path-Style URLs
          {/snippet}
          {#snippet hint()}
            Enable if your provider requires path-style buckets
            (http://host/bucket/key). Common for MinIO and self-hosted
            solutions.
          {/snippet}
          <Switch
            name="s3ForcePathStyle"
            bind:checked={model.value.adapter.s3.forcePathStyle}
          />
        </SettingItem>
      {:else}
        <SettingItem
          defaultValue={model.defaults?.adapter.s3.region}
          bind:value={model.value.adapter.s3.region}
        >
          {#snippet label()}
            Region
          {/snippet}
          {#snippet hint()}
            AWS region where your bucket is located (e.g., us-east-1).
            <a
              href="https://docs.aws.amazon.com/general/latest/gr/s3.html"
              target="_blank"
              rel="noopener noreferrer"
              class="text-info hover:underline"
            >
              View available regions
            </a>
          {/snippet}
          <Input
            name="s3Region"
            placeholder="us-east-1"
            bind:value={model.value.adapter.s3.region}
            error={errors['storage.adapter.s3.region']}
            size="md"
          />
        </SettingItem>
      {/if}

      <SettingItem
        defaultValue={model.defaults?.adapter.s3.bucket}
        bind:value={model.value.adapter.s3.bucket}
      >
        {#snippet label()}
          Bucket Name
        {/snippet}
        {#snippet hint()}
          Your S3 bucket name.
          <a
            href="https://docs.aws.amazon.com/AmazonS3/latest/userguide/UsingBucket.html#general-purpose-buckets-overview"
            target="_blank"
            rel="noopener noreferrer"
            class="text-info hover:underline"
          >
            Learn about bucket naming
          </a>
        {/snippet}
        <Input
          name="s3Bucket"
          placeholder="my-slink-bucket"
          bind:value={model.value.adapter.s3.bucket}
          error={errors['storage.adapter.s3.bucket']}
          size="md"
        />
      </SettingItem>

      {#if !model.value.adapter.s3.useCustomProvider}
        <SettingItem
          defaultValue={model.defaults?.adapter.s3.useIamRole}
          bind:value={model.value.adapter.s3.useIamRole}
        >
          {#snippet label()}
            Use IAM Role
          {/snippet}
          {#snippet hint()}
            Use the instance's IAM role or AWS default credential chain (IRSA,
            environment variables) instead of static access keys. Recommended
            when running on EC2, ECS, or EKS.
          {/snippet}
          <Switch
            name="s3UseIamRole"
            bind:checked={model.value.adapter.s3.useIamRole}
          />
        </SettingItem>
      {/if}

      {#if !model.value.adapter.s3.useIamRole}
        <SettingItem
          defaultValue={model.defaults?.adapter.s3.key}
          bind:value={model.value.adapter.s3.key}
        >
          {#snippet label()}
            Access Key ID
          {/snippet}
          {#snippet hint()}
            Your AWS Access Key ID.
            <a
              href="https://docs.aws.amazon.com/IAM/latest/UserGuide/access-key-self-managed.html#Using_CreateAccessKey"
              target="_blank"
              rel="noopener noreferrer"
              class="text-info hover:underline"
            >
              How to create access keys
            </a>
          {/snippet}
          <Input
            name="s3AccessKey"
            bind:value={model.value.adapter.s3.key}
            error={errors['storage.adapter.s3.key']}
            size="md"
          />
        </SettingItem>

        <SettingItem
          defaultValue={model.defaults?.adapter.s3.secret}
          bind:value={model.value.adapter.s3.secret}
        >
          {#snippet label()}
            Secret Access Key
          {/snippet}
          {#snippet hint()}
            Your AWS Secret Access Key
          {/snippet}
          <Input
            type="password"
            name="s3SecretKey"
            bind:value={model.value.adapter.s3.secret}
            error={errors['storage.adapter.s3.secret']}
            size="md"
          />
        </SettingItem>
      {/if}
    {/if}
  {/snippet}
</SettingsPane>
