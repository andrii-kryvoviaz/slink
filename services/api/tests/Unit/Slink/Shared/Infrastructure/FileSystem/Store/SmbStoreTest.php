<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Store;

use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IFileInfo;
use Icewind\SMB\IShare;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Exception\NotFoundException as StorageNotFoundException;
use Slink\Shared\Infrastructure\FileSystem\Store\SmbStore;
use Symfony\Component\HttpFoundation\File\File;

final class SmbStoreTest extends TestCase {
  private IShare&MockObject $share;
  private SmbStore $cache;
  private SmbStore $images;

  protected function setUp(): void {
    $this->share = $this->createMock(IShare::class);
    $this->cache = new SmbStore($this->share, 'slink/cache');
    $this->images = new SmbStore($this->share, 'slink/images');
  }

  #[Test]
  public function itPurgesOnlyFilesMatchingThePrefix(): void {
    $this->share->expects($this->once())
      ->method('dir')
      ->with('slink/cache')
      ->willReturn([
        $this->createFileInfo('test-image-w350-h350-crop.jpg', false),
        $this->createFileInfo('test-image-w500.jpg', false),
        $this->createFileInfo('test-image-thumbnails', true),
        $this->createFileInfo('other-test-image-w350.jpg', false),
        $this->createFileInfo('test-image2-w350.jpg', false),
      ]);

    $deleted = [];
    $this->share->expects($this->exactly(2))
      ->method('del')
      ->willReturnCallback(static function (string $path) use (&$deleted): bool {
        $deleted[] = $path;

        return true;
      });

    $this->cache->purge(Key::parse('test-image.jpg'));

    $this->assertSame([
      'slink/cache/test-image-w350-h350-crop.jpg',
      'slink/cache/test-image-w500.jpg',
    ], $deleted);
  }

  #[Test]
  public function itPurgesByStemForNamesWithoutExtension(): void {
    $this->share->method('dir')->willReturn([
      $this->createFileInfo('nodotname-w350.avif', false),
      $this->createFileInfo('other-w350.avif', false),
    ]);

    $this->share->expects($this->once())
      ->method('del')
      ->with('slink/cache/nodotname-w350.avif');

    $this->cache->purge(Key::parse('nodotname'));
  }

  #[Test]
  public function itPurgesWhenTheDirectoryIsMissing(): void {
    $this->share->expects($this->once())
      ->method('dir')
      ->willThrowException(new NotFoundException());

    $this->share->expects($this->never())->method('del');

    $this->cache->purge(Key::parse('test-image.jpg'));
  }

  #[Test]
  public function itContinuesPurgingWhenSomeFilesAreAlreadyGone(): void {
    $this->share->method('dir')->willReturn([
      $this->createFileInfo('test-image-w350.jpg', false),
      $this->createFileInfo('test-image-w500.jpg', false),
      $this->createFileInfo('test-image-w800.jpg', false),
    ]);

    $calls = 0;
    $this->share->expects($this->exactly(3))
      ->method('del')
      ->willReturnCallback(static function () use (&$calls): bool {
        if (++$calls === 2) {
          throw new NotFoundException();
        }

        return true;
      });

    $this->cache->purge(Key::parse('test-image.jpg'));
  }

  #[Test]
  public function itDeletesTheResolvedPathAndIgnoresMissingFiles(): void {
    $this->share->expects($this->once())
      ->method('del')
      ->with('slink/images/non-existent.jpg')
      ->willThrowException(new NotFoundException());

    $this->images->delete(Key::parse('non-existent.jpg'));
  }

  #[Test]
  public function itBuffersRemoteFileIntoMemoryStream(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/images/remote-image.jpg')
      ->willReturn($this->createStreamFromString('remote smb content'));

    $temporaryBefore = $this->countTemporaryCopies();

    $stream = $this->images->stream(Key::parse('remote-image.jpg'));

    $this->assertSame('remote smb content', stream_get_contents($stream->resource()));
    $this->assertSame($temporaryBefore, $this->countTemporaryCopies());
  }

  #[Test]
  public function itClosesResourceWhenStreamIsDestroyed(): void {
    $this->share->method('read')->willReturn($this->createStreamFromString('remote smb content'));

    $stream = $this->images->stream(Key::parse('remote-image.jpg'));
    $resource = $stream->resource();

    unset($stream);

    $this->assertFalse(is_resource($resource));
  }

  #[Test]
  public function itThrowsWhenStreamingMissingFile(): void {
    $this->share->method('read')->willThrowException(new NotFoundException());

    $this->expectException(StorageNotFoundException::class);

    $this->images->stream(Key::parse('missing.jpg'));
  }

  #[Test]
  public function itReadsSourceAsStreamForRemoteFile(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/images/remote-image.jpg')
      ->willReturn($this->createStreamFromString('remote smb content'));

    $source = $this->images->source(Key::parse('remote-image.jpg'));

    $this->assertFalse($source->hasLocalPath());
    $this->assertSame('remote smb content', stream_get_contents($source->getStream()->resource()));
  }

  #[Test]
  public function itReturnsNullWhenReadThrowsNotFound(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/cache/missing.jpg')
      ->willThrowException(new NotFoundException());

    $this->assertNull($this->cache->read(Key::parse('missing.jpg')));
  }

  #[Test]
  public function itReturnsNullWithoutReadingWhenStatReportsMissing(): void {
    $this->share->method('stat')->willThrowException(new NotFoundException());
    $this->share->expects($this->never())->method('read');

    $this->assertNull($this->cache->read(Key::parse('missing.jpg')));
  }

  #[Test]
  public function itThrowsWithoutReadingWhenStatReportsMissingOnStream(): void {
    $this->share->method('stat')->willThrowException(new NotFoundException());
    $this->share->expects($this->never())->method('read');

    $this->expectException(StorageNotFoundException::class);

    $this->images->stream(Key::parse('missing.jpg'));
  }

  #[Test]
  public function itReturnsContentWhenReadStreamYieldsString(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/cache/present.jpg')
      ->willReturn($this->createStreamFromString('cached bytes'));

    $this->assertSame('cached bytes', $this->cache->read(Key::parse('present.jpg')));
  }

  #[Test]
  public function itWritesUnderTheRootAndClosesTheWriteStream(): void {
    $resource = fopen('php://temp', 'r+');

    if ($resource === false) {
      $this->fail('Unable to create in-memory stream.');
    }

    $this->share->expects($this->once())
      ->method('write')
      ->with('slink/cache/x.jpg')
      ->willReturn($resource);

    $this->cache->write(Key::parse('x.jpg'), 'payload');

    $this->assertFalse(is_resource($resource));
  }

  #[Test]
  public function itCreatesEveryMissingDirectoryLevelBeforeWriting(): void {
    $this->share->method('stat')->willThrowException(new NotFoundException());

    $created = [];
    $this->share->expects($this->exactly(2))
      ->method('mkdir')
      ->willReturnCallback(static function (string $path) use (&$created): bool {
        $created[] = $path;

        return true;
      });

    $resource = fopen('php://temp', 'r+');
    $this->assertIsResource($resource);
    $this->share->method('write')->willReturn($resource);

    $this->cache->write(Key::parse('x.jpg'), 'payload');

    $this->assertSame(['slink/', 'slink/cache/'], $created);
  }

  #[Test]
  public function itPutsFileUnderTheRootCreatingNothingWhenPresent(): void {
    $this->share->expects($this->never())->method('mkdir');

    $this->share->expects($this->once())
      ->method('put')
      ->with($this->stringContains('upload.tmp'), 'slink/images/abc.jpg');

    $path = sys_get_temp_dir() . '/upload.tmp';
    file_put_contents($path, 'x');

    try {
      $this->images->put(Key::parse('abc.jpg'), new File($path));
    } finally {
      unlink($path);
    }
  }

  #[Test]
  public function itCountsOnlyFilesSkippingDirectoriesOnClear(): void {
    $this->share->expects($this->once())
      ->method('dir')
      ->with('slink/cache')
      ->willReturn([
        $this->createFileInfo('a-w350.jpg', false),
        $this->createFileInfo('b-w500.jpg', false),
        $this->createFileInfo('nested', true),
      ]);

    $this->share->expects($this->exactly(2))->method('del');

    $this->assertSame(2, $this->cache->clear());
  }

  #[Test]
  public function itReturnsZeroFromClearWhenTheDirectoryIsEmpty(): void {
    $this->share->method('dir')->willReturn([]);
    $this->share->expects($this->never())->method('del');

    $this->assertSame(0, $this->cache->clear());
  }

  #[Test]
  public function itReportsPresenceFromStat(): void {
    $this->share->expects($this->exactly(2))
      ->method('stat')
      ->with('slink/images/some-file.jpg')
      ->willReturnOnConsecutiveCalls(
        $this->createStub(IFileInfo::class),
        $this->throwException(new NotFoundException()),
      );

    $this->assertTrue($this->images->has(Key::parse('some-file.jpg')));
    $this->assertFalse($this->images->has(Key::parse('some-file.jpg')));
  }

  /**
   * @return resource
   */
  private function createStreamFromString(string $content) {
    $stream = fopen('php://temp', 'r+');

    if ($stream === false) {
      $this->fail('Unable to create in-memory stream.');
    }

    fwrite($stream, $content);
    rewind($stream);

    return $stream;
  }

  private function countTemporaryCopies(): int {
    $files = glob(sys_get_temp_dir() . '/slink_src_*');

    return $files === false ? 0 : count($files);
  }

  private function createFileInfo(string $name, bool $isDirectory): IFileInfo&Stub {
    $fileInfo = $this->createStub(IFileInfo::class);
    $fileInfo->method('getName')->willReturn($name);
    $fileInfo->method('getPath')->willReturn('slink/cache/' . $name);
    $fileInfo->method('isDirectory')->willReturn($isDirectory);

    return $fileInfo;
  }
}
