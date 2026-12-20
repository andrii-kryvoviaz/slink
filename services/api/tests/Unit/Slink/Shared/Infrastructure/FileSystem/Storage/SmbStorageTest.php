<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Storage;

use Icewind\SMB\IShare;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\FileSystem\Storage\SmbStorage;

final class SmbStorageTest extends TestCase {
  private IShare&MockObject $share;
  private SmbStorage $storage;

  protected function setUp(): void {
    $this->share = $this->createMock(IShare::class);

    $reflection = new \ReflectionClass(SmbStorage::class);
    $this->storage = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('share')->setValue($this->storage, $this->share);
  }

  #[Test]
  public function itStoresImagesUnderTheImagesDirectory(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/images/abc.jpg')
      ->willThrowException(new \Icewind\SMB\Exception\NotFoundException());

    $this->assertNull($this->storage->store(Area::Images)->read(Key::parse('abc.jpg')));
  }

  #[Test]
  public function itStoresCacheUnderTheCacheDirectory(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/cache/abc-w350.jpg')
      ->willThrowException(new \Icewind\SMB\Exception\NotFoundException());

    $this->assertNull($this->storage->store(Area::Cache)->read(Key::parse('abc-w350.jpg')));
  }
}
