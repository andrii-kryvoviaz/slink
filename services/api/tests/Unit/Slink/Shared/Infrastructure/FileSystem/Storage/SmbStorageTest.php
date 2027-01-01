<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Storage;

use Icewind\SMB\Exception\ConnectionException;
use Icewind\SMB\Exception\ForbiddenException;
use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IFileInfo;
use Icewind\SMB\IShare;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Exception\Storage\SmbStorageException;
use Slink\Shared\Infrastructure\FileSystem\Storage\SmbStorage;

final class SmbStorageTest extends TestCase {
  private IShare&MockObject $share;
  private SmbStorage $storage;

  protected function setUp(): void {
    $this->share = $this->createMock(IShare::class);
    $this->storage = new \ReflectionClass(SmbStorage::class)->newInstanceWithoutConstructor();
    new \ReflectionProperty(SmbStorage::class, 'share')->setValue($this->storage, $this->share);
  }

  #[Test]
  public function itStoresMediaUnderTheMediaDirectory(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/media/abc.jpg')
      ->willThrowException(new NotFoundException());

    $this->assertNull($this->storage->store(Area::Media)->read(Key::parse('abc.jpg')));
  }

  #[Test]
  public function itStoresCacheUnderTheCacheDirectory(): void {
    $this->share->expects($this->once())
      ->method('read')
      ->with('slink/cache/abc-w350.jpg')
      ->willThrowException(new NotFoundException());

    $this->assertNull($this->storage->store(Area::Cache)->read(Key::parse('abc-w350.jpg')));
  }

  #[Test]
  public function aFolderIsRenamedWhenTheTargetIsMissing(): void {
    $this->hold(['slink/images' => true]);
    $this->share->expects($this->never())->method('rmdir');
    $this->share->expects($this->once())->method('rename')->with('slink/images', 'slink/media');

    $this->storage->rename('slink/images', 'slink/media');
  }

  #[Test]
  public function anEmptyTargetFolderIsReplaced(): void {
    $this->hold(['slink/images' => true, 'slink/media' => true]);
    $this->share->expects($this->once())->method('dir')->with('slink/media')->willReturn([]);
    $this->share->expects($this->once())->method('rmdir')->with('slink/media');
    $this->share->expects($this->once())->method('rename')->with('slink/images', 'slink/media');

    $this->storage->rename('slink/images', 'slink/media');
  }

  #[Test]
  public function twoFoldersHoldingFilesStayUntouched(): void {
    $this->hold(['slink/images' => true, 'slink/media' => true]);
    $this->share->expects($this->once())->method('dir')->with('slink/media')->willReturn([$this->createStub(IFileInfo::class)]);
    $this->untouched();

    $this->storage->rename('slink/images', 'slink/media');
  }

  #[Test]
  public function aTargetThatIsAFileStaysUntouched(): void {
    $this->hold(['slink/images' => true, 'slink/media' => false]);
    $this->untouched();

    $this->storage->rename('slink/images', 'slink/media');
  }

  #[Test]
  public function aMissingSourceFolderChangesNothing(): void {
    $this->hold(['slink/media' => true]);
    $this->untouched();

    $this->storage->rename('slink/images', 'slink/media');
  }

  #[Test]
  public function aRefusedRenameIsReported(): void {
    $refusal = new ForbiddenException('slink/media');
    $this->hold(['slink/images' => true]);
    $this->share->expects($this->once())->method('rename')->willThrowException($refusal);

    try {
      $this->storage->rename('slink/images', 'slink/media');
      $this->fail('Expected the refused rename to be reported.');
    } catch (SmbStorageException $failure) {
      $this->assertSame($refusal, $failure->getPrevious());
      $this->assertStringContainsString('"slink/images" to "slink/media"', $failure->getMessage());
    }
  }

  #[Test]
  public function anotherFailureOfTheShareIsNotReadAsAMissingFolder(): void {
    $this->share->expects($this->once())
      ->method('stat')
      ->willThrowException(new ConnectionException('unreachable'));
    $this->untouched();

    $this->expectException(SmbStorageException::class);
    $this->expectExceptionMessage('Check that the share is reachable');

    $this->storage->rename('slink/images', 'slink/media');
  }

  private function untouched(): void {
    $this->share->expects($this->never())->method('rmdir');
    $this->share->expects($this->never())->method('rename');
  }

  /**
   * @param array<string, bool> $entries
   */
  private function hold(array $entries): void {
    $this->share->expects($this->atLeastOnce())
      ->method('stat')
      ->willReturnCallback(function (string $path) use ($entries): IFileInfo {
        if (!\array_key_exists($path, $entries)) {
          throw new NotFoundException();
        }

        $info = $this->createStub(IFileInfo::class);
        $info->method('getPath')->willReturn($path);
        $info->method('isDirectory')->willReturn($entries[$path]);

        return $info;
      });
  }
}
