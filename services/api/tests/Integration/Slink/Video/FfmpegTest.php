<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('sc-1021')]
final class FfmpegTest extends TestCase {
  protected function setUp(): void {
    if (!\is_file('/app/etc/runtime/ffmpeg')) {
      self::markTestSkipped('this test checks the FFmpeg of a Slink image; run inside the slink:test container');
    }
  }

  #[Test]
  public function theImageEncodesPosters(): void {
    self::assertContains('libwebp', $this->codecs('-encoders'));
  }

  #[Test]
  public function theImageDecodesUploadedVideos(): void {
    $decoders = $this->codecs('-decoders');

    self::assertSame([], \array_values(\array_diff(['h264', 'hevc', 'prores', 'vp8', 'vp9'], $decoders)));
    self::assertNotEmpty(\array_intersect(['libdav1d', 'libaom-av1'], $decoders), 'no AV1 decoder');
  }

  /**
   * @return list<string>
   */
  private function codecs(string $flag): array {
    \exec('ffmpeg -hide_banner ' . \escapeshellarg($flag), $lines, $status);

    self::assertSame(0, $status);

    return \array_map(static fn(string $line): string => \preg_split('/\s+/', \trim($line))[1] ?? '', $lines);
  }
}
