<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Storage;

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Exception\S3BucketNotConfiguredException;
use Slink\Settings\Domain\Exception\S3CredentialsNotConfiguredException;
use Slink\Settings\Domain\Exception\S3RegionNotConfiguredException;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\AmazonS3StorageSettings;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\FileSystem\Storage\AmazonS3Storage;

final class AmazonS3StorageTest extends TestCase {
  #[Test]
  public function itThrowsExceptionWhenRegionIsMissingForAws(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => '',
      'storage.adapter.s3.bucket' => 'my-bucket',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => 'secret-key',
      'storage.adapter.s3.endpoint' => null,
      'storage.adapter.s3.useCustomProvider' => false,
      'storage.adapter.s3.forcePathStyle' => false,
    ]);

    $this->expectException(S3RegionNotConfiguredException::class);

    AmazonS3StorageSettings::fromConfig($configProvider);
  }

  #[Test]
  public function itAllowsEmptyRegionForCustomProvider(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => '',
      'storage.adapter.s3.bucket' => 'my-bucket',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => 'secret-key',
      'storage.adapter.s3.endpoint' => 'http://minio:9000',
      'storage.adapter.s3.useCustomProvider' => true,
      'storage.adapter.s3.forcePathStyle' => true,
    ]);

    $settings = AmazonS3StorageSettings::fromConfig($configProvider);

    $this->assertSame('my-bucket', $settings->getBucket());
  }

  #[Test]
  public function itThrowsExceptionWhenBucketIsMissing(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => 'us-east-1',
      'storage.adapter.s3.bucket' => '',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => 'secret-key',
      'storage.adapter.s3.endpoint' => null,
      'storage.adapter.s3.useCustomProvider' => false,
      'storage.adapter.s3.forcePathStyle' => false,
    ]);

    $this->expectException(S3BucketNotConfiguredException::class);

    AmazonS3StorageSettings::fromConfig($configProvider);
  }

  #[Test]
  public function itThrowsExceptionWhenAccessKeyIsMissing(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => 'us-east-1',
      'storage.adapter.s3.bucket' => 'my-bucket',
      'storage.adapter.s3.key' => '',
      'storage.adapter.s3.secret' => 'secret-key',
      'storage.adapter.s3.endpoint' => null,
      'storage.adapter.s3.useCustomProvider' => false,
      'storage.adapter.s3.forcePathStyle' => false,
    ]);

    $this->expectException(S3CredentialsNotConfiguredException::class);

    AmazonS3StorageSettings::fromConfig($configProvider);
  }

  #[Test]
  public function itThrowsExceptionWhenSecretKeyIsMissing(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => 'us-east-1',
      'storage.adapter.s3.bucket' => 'my-bucket',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => '',
      'storage.adapter.s3.endpoint' => null,
      'storage.adapter.s3.useCustomProvider' => false,
      'storage.adapter.s3.forcePathStyle' => false,
    ]);

    $this->expectException(S3CredentialsNotConfiguredException::class);

    AmazonS3StorageSettings::fromConfig($configProvider);
  }

  #[Test]
  public function itInitializesWithValidAwsConfig(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => 'us-east-1',
      'storage.adapter.s3.bucket' => 'my-bucket',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => 'secret-key',
      'storage.adapter.s3.endpoint' => null,
      'storage.adapter.s3.useCustomProvider' => false,
      'storage.adapter.s3.forcePathStyle' => false,
    ]);

    $settings = AmazonS3StorageSettings::fromConfig($configProvider);

    $this->assertSame('us-east-1', $settings->getRegion());
    $this->assertSame('my-bucket', $settings->getBucket());
  }

  #[Test]
  public function itInitializesWithValidCustomProviderConfig(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => 'auto',
      'storage.adapter.s3.bucket' => 'my-bucket',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => 'secret-key',
      'storage.adapter.s3.endpoint' => 'http://minio:9000',
      'storage.adapter.s3.useCustomProvider' => true,
      'storage.adapter.s3.forcePathStyle' => true,
    ]);

    $settings = AmazonS3StorageSettings::fromConfig($configProvider);

    $this->assertSame('auto', $settings->getRegion());
    $this->assertTrue($settings->usesCustomProvider());
  }

  #[Test]
  public function itAutoDetectsCustomProviderWhenEndpointIsSet(): void {
    $configProvider = $this->createConfigProvider([
      'storage.adapter.s3.region' => '',
      'storage.adapter.s3.bucket' => 'my-bucket',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => 'secret-key',
      'storage.adapter.s3.endpoint' => 'http://minio:9000',
      'storage.adapter.s3.useCustomProvider' => null,
      'storage.adapter.s3.forcePathStyle' => false,
    ]);

    $settings = AmazonS3StorageSettings::fromConfig($configProvider);

    $this->assertTrue($settings->usesCustomProvider());
  }

  #[Test]
  public function itStoresImagesAtBareKeys(): void {
    $history = [];
    $storage = $this->createStorage($history);

    $storage->store(Area::Images)->write(Key::parse('abc.jpg'), 'image');

    $this->assertSame('abc.jpg', $history[0]['Key']);
  }

  #[Test]
  public function itStoresCacheUnderTheCachePrefix(): void {
    $history = [];
    $storage = $this->createStorage($history);

    $storage->store(Area::Cache)->write(Key::parse('abc-w350.jpg'), 'cached');

    $this->assertSame('cache/abc-w350.jpg', $history[0]['Key']);
  }

  /**
   * @param list<array<string, mixed>> $history
   */
  private function createStorage(array &$history): AmazonS3Storage {
    $handler = new MockHandler([new Result([])]);

    $client = new S3Client([
      'region' => 'us-east-1',
      'version' => 'latest',
      'credentials' => ['key' => 'access-key', 'secret' => 'secret-key'],
      'handler' => static function ($command, $request) use (&$history, $handler) {
        $history[] = $command->toArray();

        return $handler($command, $request);
      },
    ]);

    $settings = $this->createStub(AmazonS3StorageSettings::class);
    $settings->method('getBucket')->willReturn('my-bucket');

    $reflection = new \ReflectionClass(AmazonS3Storage::class);
    $storage = $reflection->newInstanceWithoutConstructor();

    $reflection->getProperty('client')->setValue($storage, $client);
    $reflection->getProperty('settings')->setValue($storage, $settings);

    return $storage;
  }

  /**
   * @param array<string, mixed> $config
   */
  private function createConfigProvider(array $config): ConfigurationProviderInterface {
    $configProvider = $this->createStub(ConfigurationProviderInterface::class);
    $configProvider->method('get')
      ->willReturnCallback(fn(string $key) => $config[$key] ?? null);

    return $configProvider;
  }
}
