<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Storage;

use Aws\Command;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Slink\Settings\Domain\ValueObject\Storage\AmazonS3StorageSettings;
use Slink\Shared\Infrastructure\Exception\Storage\AmazonS3Exception;
use Slink\Shared\Infrastructure\FileSystem\Storage\AmazonS3Storage;

final class AmazonS3SizeLookupTest extends TestCase {
  #[Test]
  public function itReturnsSizesByNameAndSkipsMissingObjects(): void {
    $handler = new MockHandler([
      new Result(['ContentLength' => 12]),
      new AwsException('missing', new Command('HeadObject'), ['response' => new Response(404)]),
      new Result(['ContentLength' => 0]),
    ]);
    $storage = $this->storage($handler);

    self::assertSame(['first.jpg' => 12, 'empty.jpg' => 0], $storage->fileSizes([
      'first.jpg', 'missing.jpg', 'empty.jpg', 'first.jpg',
    ]));
    self::assertSame(0, count($handler));
  }

  #[Test]
  public function itDoesNotTreatStorageFailuresAsMissingFiles(): void {
    $handler = new MockHandler([
      new AwsException('forbidden', new Command('HeadObject'), ['response' => new Response(403)]),
    ]);
    $this->expectException(AmazonS3Exception::class);
    $this->storage($handler)->fileSizes(['private.jpg']);
  }

  private function storage(MockHandler $handler): AmazonS3Storage {
    $client = new S3Client([
      'version' => 'latest',
      'region' => 'us-east-1',
      'credentials' => ['key' => 'test', 'secret' => 'test'],
      'handler' => $handler,
    ]);
    $settingsReflection = new ReflectionClass(AmazonS3StorageSettings::class);
    $settings = $settingsReflection->newInstanceWithoutConstructor();
    $settingsReflection->getProperty('bucket')->setValue($settings, 'test-bucket');
    $reflection = new ReflectionClass(AmazonS3Storage::class);
    $storage = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('client')->setValue($storage, $client);
    $reflection->getProperty('settings')->setValue($storage, $settings);
    return $storage;
  }
}
