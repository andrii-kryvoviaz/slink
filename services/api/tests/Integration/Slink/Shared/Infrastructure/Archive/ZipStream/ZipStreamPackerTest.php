<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure\Archive\ZipStream;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Infrastructure\Archive\ZipStream\ZipStreamPacker;
use ZipStream\Exception\FileSizeIncorrectException;

final class ZipStreamPackerTest extends TestCase {
  #[Test]
  public function itPacksNonSeekableSourcesToExactlyThePredictedSize(): void {
    $contents = ['first.jpg' => 'image contents', 'second.png' => str_repeat("\x89PNG", 4096)];
    $files = [];
    foreach ($contents as $name => $bytes) {
      $files[] = new ArchiveFile($name, strlen($bytes));
    }

    $packer = new ZipStreamPacker();
    $expectedSize = $packer->size($files);

    $output = $this->memoryStream();
    $package = $packer->open($output);
    foreach ($files as $file) {
      $source = $this->nonSeekableStream($contents[$file->name()]);
      $package->add($file, $source);
      fclose($source);
    }
    $package->finish();

    rewind($output);
    $archive = (string) stream_get_contents($output);
    fclose($output);

    self::assertSame($expectedSize, strlen($archive));
    self::assertSame(count($contents), $this->entryCount($archive));
    foreach ($contents as $name => $bytes) {
      self::assertStringContainsString($name, $archive);
      self::assertStringContainsString($bytes, $archive);
    }
  }

  #[Test]
  public function itPredictsTheSizeOfAnEmptyArchive(): void {
    $packer = new ZipStreamPacker();
    $output = $this->memoryStream();
    $packer->open($output)->finish();

    $stat = fstat($output);
    self::assertIsArray($stat);
    self::assertSame($packer->size([]), $stat['size']);
    fclose($output);
  }

  #[Test]
  public function itFailsWhenASourceIsShorterThanItsDeclaredSize(): void {
    $output = $this->memoryStream();
    $source = $this->nonSeekableStream('short');

    $this->expectException(FileSizeIncorrectException::class);

    try {
      (new ZipStreamPacker())->open($output)->add(new ArchiveFile('image.jpg', 100), $source);
    } finally {
      fclose($source);
      fclose($output);
    }
  }

  /** @return resource */
  private function memoryStream(): mixed {
    $stream = fopen('php://memory', 'wb+');
    self::assertIsResource($stream);

    return $stream;
  }

  /** @return resource */
  private function nonSeekableStream(string $contents): mixed {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    self::assertIsArray($sockets);
    // The whole payload is written before reading; it fits in a Unix socket buffer.
    fwrite($sockets[0], $contents);
    fclose($sockets[0]);
    self::assertFalse(stream_get_meta_data($sockets[1])['seekable']);

    return $sockets[1];
  }

  private function entryCount(string $archive): int {
    $endOfCentralDirectory = substr($archive, -22);
    self::assertSame("PK\x05\x06", substr($endOfCentralDirectory, 0, 4));

    $fields = unpack('vtotal', $endOfCentralDirectory, 10);
    self::assertIsArray($fields);

    return $fields['total'];
  }
}
