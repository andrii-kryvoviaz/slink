<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Infrastructure\MessageHandler;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Infrastructure\Message\FileOrphaned;
use Slink\Media\Infrastructure\MessageHandler\FileOrphanedHandler;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;

final class FileOrphanedHandlerTest extends TestCase {
  #[Test]
  public function itRemovesTheFileAndItsVariants(): void {
    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->once())->method('delete')->with(Key::parse('gone.png'));
    $cache = $this->createMock(StoreInterface::class);
    $cache->expects($this->once())->method('purge')->with(Key::parse('gone.png'));

    $this->handler($images, $cache)(new FileOrphaned('gone.png'));
  }

  #[Test]
  public function itFailsWhenTheFileStays(): void {
    $images = $this->createStub(StoreInterface::class);
    $images->method('delete')->willThrowException(new \RuntimeException('storage gone'));

    $this->expectExceptionObject(new \RuntimeException('storage gone'));

    $this->handler($images, $this->createStub(StoreInterface::class))(new FileOrphaned('stuck.png'));
  }

  #[Test]
  public function itFailsWhenTheVariantsStay(): void {
    $cache = $this->createStub(StoreInterface::class);
    $cache->method('purge')->willThrowException(new \RuntimeException('cache gone'));

    $this->expectExceptionObject(new \RuntimeException('cache gone'));

    $this->handler($this->createStub(StoreInterface::class), $cache)(new FileOrphaned('stuck.png'));
  }

  #[Test]
  public function itTouchesNothingForAFileNameThatIsNoKey(): void {
    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->never())->method('delete');

    $this->expectException(InvalidValueObjectException::class);

    $this->handler($images, $this->createStub(StoreInterface::class))(new FileOrphaned('../legacy.png'));
  }

  private function handler(StoreInterface $images, StoreInterface $cache): FileOrphanedHandler {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('images')->willReturn($images);
    $storage->method('cache')->willReturn($cache);

    return new FileOrphanedHandler($storage);
  }
}
