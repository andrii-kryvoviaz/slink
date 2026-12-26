<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Console\Command\Media;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Infrastructure\ChunkedUpload\Storage\ChunkStorageInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use UI\Console\Command\Media\ChunkedUploadGarbageCollectCommand;

final class ChunkedUploadGarbageCollectCommandTest extends TestCase {
  #[Test]
  public function itDeletesUploadsOlderThanTheCutoffAndKeepsRecentOnes(): void {
    $now = \time();

    $storage = $this->createStub(ChunkStorageInterface::class);
    $storage->method('listUploadIds')->willReturn(['old', 'fresh', 'missing']);
    $storage->method('lastModified')->willReturnMap([
      ['old', $now - 100000],
      ['fresh', $now],
      ['missing', null],
    ]);

    $deleted = [];
    $storage->method('deleteUpload')->willReturnCallback(static function (string $uploadId) use (&$deleted): void {
      $deleted[] = $uploadId;
    });

    $tester = $this->tester($storage);
    $exitCode = $tester->execute([]);

    self::assertSame(0, $exitCode);
    self::assertSame(['old'], $deleted);
  }

  #[Test]
  public function itRespectsTheGraceOption(): void {
    $now = \time();

    $storage = $this->createMock(ChunkStorageInterface::class);
    $storage->method('listUploadIds')->willReturn(['borderline']);
    $storage->method('lastModified')->willReturn($now - 5000);

    $storage->expects(self::never())->method('deleteUpload');

    $tester = $this->tester($storage);
    $exitCode = $tester->execute(['--grace' => '1000000']);

    self::assertSame(0, $exitCode);
  }

  #[Test]
  public function itRemovesOnlyUploadFoldersThatWereLeftBehind(): void {
    $limit = 3600 + 7200;
    $abandoned = $this->folder('slink_upload_' . ID::generate(), $limit + 60);
    $running = $this->folder('slink_upload_' . ID::generate(), $limit - 60);
    $foreign = $this->folder('slink_upload_backup', $limit + 60);
    $prefixed = $this->folder('my_slink_upload_' . ID::generate(), $limit + 60);
    $target = $this->folder('linked_' . ID::generate(), $limit + 60);
    $link = \sys_get_temp_dir() . '/slink_upload_' . ID::generate();
    \symlink($target, $link);

    try {
      self::assertSame(0, $this->tester($this->createStub(ChunkStorageInterface::class))->execute([]));

      self::assertDirectoryDoesNotExist($abandoned);

      foreach ([$running, $foreign, $prefixed, $target] as $kept) {
        self::assertFileExists($kept . '/photo.jpg');
      }

      self::assertTrue(\is_link($link));
    } finally {
      new Filesystem()->remove([$link, $abandoned, $running, $foreign, $prefixed, $target]);
    }
  }

  private function folder(string $name, int $age): string {
    $path = \sys_get_temp_dir() . '/' . $name;
    \mkdir($path, 0700);
    \file_put_contents($path . '/photo.jpg', 'original');
    \touch($path, \time() - $age);

    return $path;
  }

  private function tester(ChunkStorageInterface $storage): CommandTester {
    return new CommandTester(new ChunkedUploadGarbageCollectCommand($storage));
  }
}
