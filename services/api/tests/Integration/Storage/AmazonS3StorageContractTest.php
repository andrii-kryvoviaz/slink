<?php

declare(strict_types=1);

namespace Tests\Integration\Storage;

use Aws\S3\S3Client;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Settings\Domain\ValueObject\Storage\AmazonS3StorageSettings;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Encryption\EncryptionRegistry;
use Slink\Shared\Infrastructure\Encryption\EncryptionService;
use Slink\Shared\Infrastructure\FileSystem\Storage\AbstractStorage;
use Slink\Shared\Infrastructure\FileSystem\Storage\AmazonS3Storage;

#[Group('storage-integration')]
final class AmazonS3StorageContractTest extends StorageContractTestCase {
  private const int BULK_OBJECT_COUNT = 1001;

  #[\Override]
  protected static function backendName(): string {
    return 'S3';
  }

  #[\Override]
  protected static function probeBackend(): bool {
    return StorageTestEnvironment::probeHttp(StorageTestEnvironment::s3Endpoint() . '/healthz');
  }

  #[\Override]
  protected static function createStorage(): AbstractStorage {
    EncryptionRegistry::setService(new EncryptionService('storage-integration-test-secret'));

    return new AmazonS3Storage(self::createConfigurationProvider(self::configuration()));
  }

  #[\Override]
  protected static function imageRoot(): string {
    return '';
  }

  #[\Override]
  protected static function cacheRoot(): string {
    return 'cache';
  }

  #[\Override]
  protected static function present(string $path): bool {
    try {
      self::client()->headObject(['Bucket' => StorageTestEnvironment::s3Bucket(), 'Key' => $path]);

      return true;
    } catch (\Exception) {
      return false;
    }
  }

  #[Test]
  public function itClearsCacheBeyondSingleListingPage(): void {
    $this->cache()->clear();
    $this->writeBulkCacheEntries($this->uniqueKey('bulk-clear', 'jpg'));

    self::assertSame(
      self::BULK_OBJECT_COUNT,
      $this->cache()->clear(),
      $this->describe('clear must delete and count every cache entry across all listing pages'),
    );
    self::assertSame(
      0,
      $this->cache()->clear(),
      $this->describe('no cache entry may remain after clear'),
    );
  }

  #[Test]
  public function itPurgesImageCacheVariantsBeyondSingleListingPage(): void {
    $this->cache()->clear();
    $key = $this->uniqueKey('bulk-variants', 'jpg');
    $this->putFixture($key);
    $this->writeBulkCacheEntries($key);

    $this->cache()->purge($key);

    self::assertTrue(
      $this->images()->has($key),
      $this->describe('purge must leave the original ' . $key->toString() . ' in place'),
    );
    self::assertSame(
      0,
      $this->cache()->clear(),
      $this->describe('purge must remove every cache variant of ' . $key->toString() . ' across all listing pages'),
    );
  }

  private static function client(): S3Client {
    return new S3Client(AmazonS3StorageSettings::fromConfig(self::createConfigurationProvider(self::configuration()))->toClientConfig());
  }

  /**
   * @return array<string, mixed>
   */
  private static function configuration(): array {
    return [
      'storage.adapter.s3.region' => 'us-east-1',
      'storage.adapter.s3.bucket' => StorageTestEnvironment::s3Bucket(),
      'storage.adapter.s3.key' => StorageTestEnvironment::s3Key(),
      'storage.adapter.s3.secret' => StorageTestEnvironment::s3Secret(),
      'storage.adapter.s3.endpoint' => StorageTestEnvironment::s3Endpoint(),
      'storage.adapter.s3.useCustomProvider' => true,
      'storage.adapter.s3.forcePathStyle' => true,
      'storage.adapter.s3.useIamRole' => false,
    ];
  }

  private function writeBulkCacheEntries(Key $key): void {
    $this->writeCacheEntries(array_map(static fn(int $index): Key => $key->variant('w' . $index), range(1, self::BULK_OBJECT_COUNT)));
  }
}
