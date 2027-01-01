<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Video\Domain\Exception\UnreadableVideoException;
use Slink\Video\Infrastructure\Ffmpeg\Ffprobe;
use Slink\Video\Infrastructure\Ffmpeg\VideoAnalyzer;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\VideoFixtures;

#[Group('sc-1022')]
final class FfprobeTest extends TestCase {
  use VideoFixtures;

  private const array limits = ['clusters' => 20, 'frames' => 20_000, 'memory' => 2 * 1024 * 1024];

  #[Test]
  public function aPlaylistIsRefusedWithoutBeingFollowed(): void {
    $server = \stream_socket_server('tcp://127.0.0.1:0');
    self::assertIsResource($server);
    $playlist = \sprintf(
      "#EXTM3U\n#EXT-X-TARGETDURATION:1\n#EXTINF:1.0,\nhttp://%s/segment.ts\n#EXT-X-ENDLIST\n",
      (string) \stream_socket_get_name($server, false),
    );

    try {
      $this->assertUnreadable($playlist, 'playlist.m3u8');
      self::assertFalse(@\stream_socket_accept($server, 0), 'The playlist was followed over the network.');
    } finally {
      \fclose($server);
    }
  }

  #[Test]
  #[TestWith(["YUV4MPEG2 W2 H2 F25:1\nFRAME\nabcdef"])]
  #[TestWith(["ffconcat version 1.0\nfile clip.mp4\n"])]
  public function aContainerThatIsNeitherMp4NorMatroskaIsRefused(string $bytes): void {
    $this->assertUnreadable($bytes, 'clip.mp4');
  }

  #[Test]
  public function theLengthOfAFileWithManyFramesIsFoundInLittleMemory(): void {
    $clusters = '';

    for ($cluster = 1; $cluster <= self::limits['clusters']; $cluster++) {
      $blocks = "\xE7\x84" . \pack('N', $cluster * self::limits['frames']);

      for ($frame = 0; $frame < self::limits['frames']; $frame++) {
        $blocks .= "\xA3\x85\x81" . \pack('n', $frame) . "\x00\x00";
      }

      $clusters .= "\x1F\x43\xB6\x75\x08" . \substr(\pack('J', \strlen($blocks)), 4) . $blocks;
    }

    $file = $this->uploadedBytes($this->videoBytes('headerless.webm') . $clusters, 'clip.webm', 'video/webm');
    unset($blocks, $clusters);
    new Ffprobe()->duration($this->uploadedVideo('headerless.webm', 'video/webm'));
    \memory_reset_peak_usage();
    $before = \memory_get_usage();

    $duration = new Ffprobe()->duration($file);

    self::assertLessThan(self::limits['memory'], \memory_get_peak_usage() - $before);
    self::assertEqualsWithDelta((self::limits['clusters'] + 1) * self::limits['frames'] / 1000, $duration, 0.2);
  }

  private function assertUnreadable(string $bytes, string $name): void {
    $file = $this->uploadedBytes($bytes, $name, 'video/mp4');

    try {
      new VideoAnalyzer(new Ffprobe())->analyze($file, VideoFormat::MP4);
      self::fail('The probe read a file it must refuse.');
    } catch (UnreadableVideoException) {
      $this->addToAssertionCount(1);
    }
  }
}
