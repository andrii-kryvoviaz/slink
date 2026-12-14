<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Slink\Collection\Application\Service\CollectionArchiveWriter;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Domain\Archive\ArchiveFormat;
use Slink\Shared\Domain\Archive\ArchivePackageInterface;
use Slink\Shared\Domain\Archive\ArchivePackerInterface;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Infrastructure\Exception\NotFoundException;

final class CollectionArchiveWriterTest extends TestCase {
  #[Test]
  public function itMeasuresTheArchiveUsingImageMetadataWithoutReadingStorage(): void {
    $storage = $this->createMock(StorageInterface::class);
    $storage->expects(self::never())->method('readStream');

    $packer = $this->createMock(ArchivePackerInterface::class);
    $packer->method('format')->willReturn(ArchiveFormat::Zip);
    $packer->expects(self::once())
      ->method('size')
      ->with(self::equalTo([new ArchiveFile('1-image.jpg', 14)]))
      ->willReturn(150);

    $prepared = (new CollectionArchiveWriter($storage, $packer, new NullLogger()))->prepare(new CollectionArchive('Test', [
      ['fileName' => 'image.jpg', 'size' => 14],
    ]));

    self::assertSame('Test', $prepared->getName());
    self::assertSame(150, $prepared->getSize());
  }

  #[Test]
  public function itFeedsEachPreparedFileToThePackageAndFinishesIt(): void {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('readStream')->willReturnCallback(static function (): FileStream {
      $stream = fopen('php://memory', 'wb+');
      self::assertIsResource($stream);
      return new FileStream($stream);
    });

    $file = new ArchiveFile('1-image.jpg', 14);
    $package = $this->createMock(ArchivePackageInterface::class);
    $package->expects(self::once())->method('add')->with(self::equalTo($file), self::callback('is_resource'));
    $package->expects(self::once())->method('finish');
    $packer = $this->createStub(ArchivePackerInterface::class);
    $packer->method('format')->willReturn(ArchiveFormat::Zip);
    $packer->method('open')->willReturn($package);
    $output = fopen('php://memory', 'wb+');
    self::assertIsResource($output);

    $writer = new CollectionArchiveWriter($storage, $packer, new NullLogger());
    $writer->prepare(new CollectionArchive('Test', [['fileName' => 'image.jpg', 'size' => 14]]))->writeTo($output);
    fclose($output);
  }

  #[Test]
  public function itStopsAndLogsWhenAFileIsMissingAtStreamingTime(): void {
    $storage = $this->createStub(StorageInterface::class);
    $failure = new NotFoundException();
    $storage->method('readStream')->willThrowException($failure);
    $package = $this->createMock(ArchivePackageInterface::class);
    $package->expects(self::never())->method('finish');
    $packer = $this->createStub(ArchivePackerInterface::class);
    $packer->method('format')->willReturn(ArchiveFormat::Zip);
    $packer->method('open')->willReturn($package);
    $output = fopen('php://memory', 'wb+');
    self::assertIsResource($output);

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects(self::once())->method('error')->with(
      'Collection archive download aborted mid-stream',
      ['exception' => $failure],
    );

    try {
      $writer = new CollectionArchiveWriter($storage, $packer, $logger);
      $writer->prepare(new CollectionArchive('Test', [['fileName' => 'gone.jpg', 'size' => 14]]))->writeTo($output);
    } finally {
      fclose($output);
    }
  }
}
