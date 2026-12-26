<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Storage\Infrastructure\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Storage\Domain\Service\StorageUsageProviderLocatorInterface;
use Slink\Storage\Infrastructure\Provider\AmazonS3StorageUsageProvider;
use Slink\Storage\Infrastructure\Provider\LocalStorageUsageProvider;
use Slink\Storage\Infrastructure\Provider\SmbStorageUsageProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class StorageUsageProviderLocatorTest extends KernelTestCase {
  /**
   * @param class-string $expected
   */
  #[Test]
  #[TestWith([StorageProvider::Local, LocalStorageUsageProvider::class])]
  #[TestWith([StorageProvider::SmbShare, SmbStorageUsageProvider::class])]
  #[TestWith([StorageProvider::AmazonS3, AmazonS3StorageUsageProvider::class])]
  public function itResolvesTheUsageProviderOfEachStorage(StorageProvider $storage, string $expected): void {
    /** @var StorageUsageProviderLocatorInterface $locator */
    $locator = self::getContainer()->get(StorageUsageProviderLocatorInterface::class);

    self::assertInstanceOf($expected, $locator->getProvider($storage));
  }
}
