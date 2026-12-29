<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure\FileSystem;

use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Infrastructure\FileSystem\Storage\AmazonS3Storage;
use Slink\Shared\Infrastructure\FileSystem\Storage\LocalStorage;
use Slink\Shared\Infrastructure\FileSystem\Storage\SmbStorage;
use Slink\Shared\Infrastructure\FileSystem\StorageProviderLocator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Service\ServiceProviderInterface;

final class StorageProviderLocatorTest extends KernelTestCase {
  #[Test]
  public function itProvidesAStorageForEveryProvider(): void {
    $locator = self::getContainer()->get(StorageProviderLocator::class);

    /** @var ServiceProviderInterface<object> $storages */
    $storages = new \ReflectionProperty(StorageProviderLocator::class, 'locator')->getValue($locator);

    self::assertEqualsCanonicalizing(\array_column(StorageProvider::cases(), 'value'), \array_keys($storages->getProvidedServices()));
    self::assertEquals(
      ['local' => LocalStorage::class, 'smb' => SmbStorage::class, 's3' => AmazonS3Storage::class],
      $storages->getProvidedServices(),
    );
  }
}
