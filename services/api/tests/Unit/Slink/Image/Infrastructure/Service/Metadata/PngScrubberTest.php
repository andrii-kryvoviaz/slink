<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Infrastructure\Service\Metadata;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Image\Infrastructure\Service\Metadata\BinaryFile;
use Slink\Image\Infrastructure\Service\Metadata\PngScrubber;

final class PngScrubberTest extends TestCase {
  private const string SIGNATURE = "\x89PNG\r\n\x1a\n";

  #[Test]
  #[TestWith(['PLTE', true])]
  #[TestWith(['tRNS', true])]
  #[TestWith(['cHRM', true])]
  #[TestWith(['gAMA', true])]
  #[TestWith(['iCCP', true])]
  #[TestWith(['sBIT', true])]
  #[TestWith(['sRGB', true])]
  #[TestWith(['cICP', true])]
  #[TestWith(['mDCV', true])]
  #[TestWith(['cLLI', true])]
  #[TestWith(['bKGD', true])]
  #[TestWith(['hIST', true])]
  #[TestWith(['pHYs', true])]
  #[TestWith(['sPLT', true])]
  #[TestWith(['eXIf', false])]
  #[TestWith(['tEXt', false])]
  #[TestWith(['zTXt', false])]
  #[TestWith(['iTXt', false])]
  #[TestWith(['tIME', false])]
  #[TestWith(['caBX', false])]
  #[TestWith(['XXXX', false])]
  public function itKeepsOnlyTheChunksThatAffectRendering(string $type, bool $kept): void {
    $start = self::SIGNATURE . $this->chunk('IHDR', 'header');
    $end = $this->chunk('IDAT', 'pixels') . $this->chunk('IEND', '');
    $chunk = $this->chunk($type, 'payload');

    $expected = $start . $end;
    if ($kept) {
      $expected = $start . $chunk . $end;
    }

    self::assertSame(\bin2hex($expected), \bin2hex($this->scrub($start . $chunk . $end)));
  }

  private function scrub(string $bytes): string {
    $source = (string) \tempnam(\sys_get_temp_dir(), 'slink_png_');
    $target = $source . '.scrubbed';
    \file_put_contents($source, $bytes);

    try {
      new PngScrubber()->scrub(BinaryFile::read($source), BinaryFile::create($target), null);

      return (string) \file_get_contents($target);
    } finally {
      \unlink($source);
      \unlink($target);
    }
  }

  private function chunk(string $type, string $data): string {
    return \pack('N', \strlen($data)) . $type . $data . \pack('N', \crc32($type . $data));
  }
}
