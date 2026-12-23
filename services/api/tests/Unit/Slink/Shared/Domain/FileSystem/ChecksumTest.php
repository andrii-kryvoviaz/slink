<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Domain\FileSystem;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\FileSystem\Checksum;

final class ChecksumTest extends TestCase {
  /**
   * @return iterable<string, array{string, string}>
   */
  public static function knownValues(): iterable {
    yield 'text' => ['abc', 'a9993e364706816aba3e25717850c26c9cd0d89d'];
    yield 'empty' => ['', 'da39a3ee5e6b4b0d3255bfef95601890afd80709'];
  }

  #[Test]
  #[DataProvider('knownValues')]
  public function itIsTakenFromContent(string $content, string $expected): void {
    $this->assertSame($expected, Checksum::ofContent($content)->toString());
  }

  #[Test]
  #[DataProvider('knownValues')]
  public function itIsTakenFromAFile(string $content, string $expected): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'checksum');

    try {
      file_put_contents($path, $content);

      $this->assertSame($expected, Checksum::ofFile($path)->toString());
    } finally {
      unlink($path);
    }
  }

  #[Test]
  public function itRefusesAFileThatCannotBeRead(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Could not read missing.png to calculate its checksum');

    Checksum::ofFile(sys_get_temp_dir() . '/checksum/missing.png');
  }
}
