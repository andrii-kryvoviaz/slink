<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Infrastructure\Ffmpeg;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Video\Domain\Exception\NoVideoStreamException;
use Slink\Video\Domain\Exception\UnreadableVideoException;
use Slink\Video\Infrastructure\Ffmpeg\Ffprobe;
use Slink\Video\Infrastructure\Ffmpeg\VideoAnalyzer;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\FakesFfprobe;

#[Group('sc-1022')]
final class VideoAnalyzerTest extends TestCase {
  use FakesFfprobe;

  private const array PICTURE = ['width' => 640, 'height' => 360];

  #[Test]
  #[TestWith([0, 640, 360])]
  #[TestWith([180, 640, 360])]
  #[TestWith([90, 360, 640])]
  #[TestWith([-90, 360, 640])]
  #[TestWith([270, 360, 640])]
  #[TestWith([-270, 360, 640])]
  public function aVideoIsDescribedAsItIsDisplayed(int $rotation, int $width, int $height): void {
    $this->answer([[...self::PICTURE, 'side_data_list' => [['rotation' => $rotation]]]], '1.23456');

    self::assertEquals(new Video(new Dimensions($width, $height), 1.235, poster: Poster::Pending), $this->analyze());
  }

  #[Test]
  public function aVideoThatLastsNoTimeIsAccepted(): void {
    $this->answer([self::PICTURE], '0.000000');

    self::assertEquals(new Video(new Dimensions(640, 360), 0.0, poster: Poster::Pending), $this->analyze());
  }

  #[Test]
  public function aFileWithoutAPictureHasNoVideoStream(): void {
    $this->answer([], 'N/A');

    $this->expectException(NoVideoStreamException::class);

    $this->analyze();
  }

  /**
   * @param array<string, mixed> $facts
   */
  #[Test]
  #[TestWith([['width' => 0, 'height' => 0]], 'no size')]
  #[TestWith([['width' => 0]], 'no width')]
  #[TestWith([['height' => 0]], 'no height')]
  #[TestWith([['width' => null, 'height' => null]], 'an unknown size')]
  #[TestWith([['width' => -640]], 'a negative width')]
  #[TestWith([[], '-1.500000'], 'a negative length')]
  #[TestWith([[], 'N/A'], 'an unknown length')]
  #[TestWith([[], 'N/A', 'exit 1'], 'packets that cannot be read')]
  public function aPictureThatCannotBeRealIsUnreadable(array $facts, string $duration = '1.500000', string $packets = ':'): void {
    $this->answer([[...self::PICTURE, ...$facts]], $duration, $packets);

    $this->expectException(UnreadableVideoException::class);

    $this->analyze();
  }

  #[Test]
  #[TestWith(['exit 1'], 'a non-zero exit')]
  #[TestWith(['kill -SEGV $$'], 'a crash')]
  #[TestWith(['kill -KILL $$'], 'a kill')]
  #[TestWith(['echo "not a report"'], 'no report')]
  public function aProbeThatFailsMakesTheVideoUnreadable(string $script): void {
    $this->install($script);

    $this->expectException(UnreadableVideoException::class);

    $this->analyze();
  }

  private function analyze(): Video {
    return new VideoAnalyzer(new Ffprobe())->analyze(new File(__FILE__), VideoFormat::MP4);
  }
}
