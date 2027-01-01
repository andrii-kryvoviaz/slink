<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Infrastructure\Ffmpeg;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Video\Infrastructure\Ffmpeg\Ffmpeg;
use Slink\Video\Infrastructure\Ffmpeg\FrameExtractor;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\Sample;

#[Group('sc-1023')]
final class FrameExtractorTest extends TestCase {
  private string $directory = '';

  protected function setUp(): void {
    $this->directory = \sys_get_temp_dir() . '/slink_ffmpeg_' . \bin2hex(\random_bytes(8));
    $filesystem = new Filesystem();
    $filesystem->copy(Sample::path('clip.mp4'), $this->directory . '/clip.mp4');
    $filesystem->dumpFile($this->directory . '/list.mp4', "ffconcat version 1.0\nfile 'clip.mp4'\n");
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->directory);
  }

  #[Test]
  public function aListThatPointsAtAnotherFileIsNotFollowed(): void {
    $frames = new FrameExtractor(new Ffmpeg());

    self::assertTrue($frames->extract(new File($this->directory . '/clip.mp4'), $this->directory . '/clip.png', 0.1));
    self::assertStringStartsWith("\x89PNG", (string) \file_get_contents($this->directory . '/clip.png'));
    self::assertFalse($frames->extract(new File($this->directory . '/list.mp4'), $this->directory . '/list.png', 0.1));
  }

  #[Test]
  #[TestWith(['anamorphic.mp4', 0.1, 1024, 576])]
  #[TestWith(['anamorphic.mp4', null, 1024, 576])]
  #[TestWith(['anamorphic90.mp4', 0.1, 576, 1024])]
  #[TestWith(['anamorphic90.mp4', null, 576, 1024])]
  #[TestWith(['narrow.mp4', 0.1, 8192, 128])]
  #[TestWith(['narrow.mp4', null, 8192, 128])]
  #[TestWith(['narrow90.mp4', 0.1, 128, 8192])]
  #[TestWith(['narrow90.mp4', null, 128, 8192])]
  #[TestWith(['tall.mp4', 0.1, 64, 8192])]
  #[TestWith(['tall.mp4', null, 64, 8192])]
  #[TestWith(['heavy.mp4', 0.1, 8192, 2160])]
  #[TestWith(['heavy.mp4', null, 8192, 2160])]
  #[TestWith(['eight.mp4', 0.1, 8192, 4320])]
  #[TestWith(['eight.mp4', null, 8192, 4320])]
  #[TestWith(['stretched.mp4', 0.1, 320, 180])]
  #[TestWith(['stretched.mp4', null, 320, 180])]
  #[TestWith(['clip.mp4', 0.1, 320, 180])]
  #[TestWith(['clip.mp4', null, 320, 180])]
  public function aFrameHasSquarePixels(string $fixture, ?float $moment, int $width, int $height): void {
    $frame = $this->directory . '/frame.png';

    self::assertTrue(new FrameExtractor(new Ffmpeg())->extract(new File(Sample::path($fixture)), $frame, $moment));
    self::assertSame([$width, $height], \array_slice(\getimagesize($frame) ?: [], 0, 2));
  }
}
