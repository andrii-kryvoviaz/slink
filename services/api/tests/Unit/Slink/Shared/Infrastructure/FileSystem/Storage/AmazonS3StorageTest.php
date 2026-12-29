<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Storage;

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\AmazonS3StorageSettings;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Encryption\EncryptionRegistry;
use Slink\Shared\Infrastructure\Encryption\EncryptionService;
use Slink\Shared\Infrastructure\FileSystem\Storage\AmazonS3Storage;

final class AmazonS3StorageTest extends TestCase {
  protected function setUp(): void {
    EncryptionRegistry::setService(new EncryptionService('test-secret-key'));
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

  #[Test]
  public function itUsesAChangedBucketAfterAReset(): void {
    $settings = [
      'storage.adapter.s3.region' => 'us-east-1',
      'storage.adapter.s3.bucket' => 'first',
      'storage.adapter.s3.key' => 'access-key',
      'storage.adapter.s3.secret' => 'secret-key',
    ];
    $configuration = $this->createStub(ConfigurationProviderInterface::class);
    $configuration->method('get')->willReturnCallback(static function (string $key) use (&$settings): mixed {
      return $settings[$key] ?? null;
    });
    $storage = new AmazonS3Storage($configuration);
    $this->assertSame('first', $this->bucket($storage));

    $storage->reset();
    $settings['storage.adapter.s3.bucket'] = 'second';

    $this->assertSame('second', $this->bucket($storage));
  }

  private function bucket(AmazonS3Storage $storage): string {
    $store = $storage->store(Area::Images);

    return new \ReflectionProperty($store, 'bucket')->getValue($store);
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
}
