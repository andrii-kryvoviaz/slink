<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Application\Service\CollectionArchiveWriter;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\CollectionArchiveEntry;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchiveEntry;
use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Domain\Archive\ArchivePackageInterface;
use Slink\Shared\Domain\Archive\ArchivePackerInterface;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Infrastructure\Exception\NotFoundException;

final class CollectionArchiveWriterTest extends TestCase {
  #[Test]
  public function itSkipsMissingFilesAndMeasuresTheRest(): void {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('fileSize')->willReturnCallback(static fn (string $name): int => match ($name) {
      'missing.jpg' => throw new NotFoundException(),
      default => 14,
    });

    $packer = $this->createMock(ArchivePackerInterface::class);
    $packer->expects(self::once())
      ->method('size')
      ->with(self::callback(static fn (array $files): bool => $files == [new ArchiveFile('0001-image.jpg', 14)]))
      ->willReturn(150);

    $prepared = (new CollectionArchiveWriter($storage, $packer))->prepare(new CollectionArchive('Test', [
      new CollectionArchiveEntry('image.jpg', '0001-image.jpg'),
      new CollectionArchiveEntry('missing.jpg', '0002-missing.jpg'),
    ]));

    self::assertSame('Test', $prepared->getName());
    self::assertSame(150, $prepared->getSize());
    self::assertCount(1, $prepared->getEntries());
    self::assertSame('image.jpg', $prepared->getEntries()[0]->getStorageFileName());
  }

  #[Test]
  public function itIsEmptyWhenEveryFileIsMissing(): void {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('fileSize')->willThrowException(new NotFoundException());
    $packer = $this->createStub(ArchivePackerInterface::class);

    $prepared = (new CollectionArchiveWriter($storage, $packer))->prepare(new CollectionArchive('Test', [
      new CollectionArchiveEntry('missing.jpg', '0001-missing.jpg'),
    ]));

    self::assertTrue($prepared->isEmpty());
  }

  #[Test]
  public function itFeedsEachPreparedFileToThePackageAndFinishesIt(): void {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('readStream')->willReturnCallback(static function (): FileStream {
      $stream = fopen('php://memory', 'wb+');
      self::assertIsResource($stream);
      return new FileStream($stream);
    });

    $file = new ArchiveFile('0001-image.jpg', 14);
    $package = $this->createMock(ArchivePackageInterface::class);
    $package->expects(self::once())->method('add')->with($file, self::callback('is_resource'));
    $package->expects(self::once())->method('finish');
    $packer = $this->createStub(ArchivePackerInterface::class);
    $packer->method('open')->willReturn($package);
    $output = fopen('php://memory', 'wb+');
    self::assertIsResource($output);

    (new CollectionArchiveWriter($storage, $packer))->write(
      new PreparedCollectionArchive('Test', [new PreparedCollectionArchiveEntry('image.jpg', $file)], 150),
      $output,
    );
    fclose($output);
  }

  #[Test]
  public function itFailsWhenAFileDisappearsAfterPreparation(): void {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('readStream')->willThrowException(new NotFoundException());
    $package = $this->createMock(ArchivePackageInterface::class);
    $package->expects(self::never())->method('finish');
    $packer = $this->createStub(ArchivePackerInterface::class);
    $packer->method('open')->willReturn($package);
    $output = fopen('php://memory', 'wb+');
    self::assertIsResource($output);

    $this->expectException(NotFoundException::class);

    try {
      (new CollectionArchiveWriter($storage, $packer))->write(
        new PreparedCollectionArchive('Test', [
          new PreparedCollectionArchiveEntry('gone.jpg', new ArchiveFile('0001-gone.jpg', 14)),
        ], 150),
        $output,
      );
    } finally {
      fclose($output);
    }
  }
}
