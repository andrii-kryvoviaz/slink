<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Infrastructure\Ffmpeg;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Video\Domain\Exception\UnreadableVideoException;
use Slink\Video\Infrastructure\Ffmpeg\Ffmpeg;
use Slink\Video\Infrastructure\Ffmpeg\Stripper;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\Sample;

#[Group('sc-2346')]
final class StripperTest extends TestCase {
  private const string PLAYLIST = "ffconcat version 1.0\nfile 'clip.mp4'\n";

  private string $directory = '';

  protected function setUp(): void {
    $this->directory = \sys_get_temp_dir() . '/slink_strip_' . \bin2hex(\random_bytes(8));
    $filesystem = new Filesystem();
    $filesystem->copy(Sample::path('clip.mp4'), $this->directory . '/clip.mp4');
    $filesystem->dumpFile($this->directory . '/list.mp4', self::PLAYLIST);
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->directory);
  }

  #[Test]
  public function aVideoIsRewritten(): void {
    $path = $this->directory . '/clip.mp4';

    new Stripper(new Ffmpeg())->strip($path, VideoFormat::MP4);

    self::assertSame('ftyp', \substr((string) \file_get_contents($path), 4, 4));
    self::assertFileNotEquals(Sample::path('clip.mp4'), $path);
  }

  #[Test]
  public function aListThatPointsAtAnotherFileIsNotFollowed(): void {
    $path = $this->directory . '/list.mp4';

    try {
      new Stripper(new Ffmpeg())->strip($path, VideoFormat::MP4);
      self::fail('The list was read as a video.');
    } catch (UnreadableVideoException) {
      self::assertStringEqualsFile($path, self::PLAYLIST);
      self::assertSame(['clip.mp4', 'list.mp4'], \array_values(\array_diff((array) \scandir($this->directory), ['.', '..'])));
    }
  }
}
