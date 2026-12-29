<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Infrastructure\Ffmpeg;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Video\Domain\Exception\NoVideoStreamException;
use Slink\Video\Domain\Exception\UnreadableVideoException;
use Slink\Video\Infrastructure\Ffmpeg\Ffprobe;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\FakesFfprobe;
use Tests\Support\Sample;

#[Group('sc-1022')]
final class FfprobeTest extends TestCase {
  use FakesFfprobe;

  private const array PICTURE = ['width' => 640, 'height' => 360];

  /**
   * @return iterable<string, array{array<string, mixed>, Dimensions}>
   */
  public static function pictures(): iterable {
    $turned = [...self::PICTURE, 'side_data_list' => [[], ['rotation' => -90]]];

    yield 'a plain picture' => [self::PICTURE, new Dimensions(640, 360)];
    yield 'a rotated picture' => [$turned, new Dimensions(360, 640)];
    yield 'a picture with wide pixels' => [[...self::PICTURE, 'sample_aspect_ratio' => '64:45'], new Dimensions(910, 360)];
    yield 'a picture with narrow pixels' => [[...self::PICTURE, 'sample_aspect_ratio' => '8:9'], new Dimensions(569, 360)];
    yield 'a rotated picture with wide pixels' => [[...$turned, 'sample_aspect_ratio' => '64:45'], new Dimensions(360, 910)];
    yield 'a picture with square pixels' => [[...self::PICTURE, 'sample_aspect_ratio' => '1:1'], new Dimensions(640, 360)];
    yield 'a picture with an unknown pixel shape' => [[...self::PICTURE, 'sample_aspect_ratio' => '0:1'], new Dimensions(640, 360)];
    yield 'a picture with no pixel shape' => [[...self::PICTURE, 'sample_aspect_ratio' => 'N/A'], new Dimensions(640, 360)];
    yield 'a picture with the widest pixels' => [[...self::PICTURE, 'sample_aspect_ratio' => '4:1'], new Dimensions(2560, 360)];
    yield 'a picture with the narrowest pixels' => [[...self::PICTURE, 'sample_aspect_ratio' => '1:4'], new Dimensions(160, 360)];
    yield 'a picture with pixels too wide to be real' => [[...self::PICTURE, 'sample_aspect_ratio' => '401:100'], new Dimensions(640, 360)];
    yield 'a picture with pixels too narrow to be real' => [[...self::PICTURE, 'sample_aspect_ratio' => '100:401'], new Dimensions(640, 360)];
    yield 'a picture that wide pixels make too large' => [[...self::PICTURE, 'width' => 8192, 'sample_aspect_ratio' => '2:1'], new Dimensions(8192, 360)];
    yield 'a large picture with narrow pixels' => [[...self::PICTURE, 'width' => 8192, 'height' => 2160, 'sample_aspect_ratio' => '1:2'], new Dimensions(4096, 2160)];
    yield 'a large rotated picture with narrow pixels' => [[...$turned, 'width' => 8192, 'height' => 2160, 'sample_aspect_ratio' => '1:2'], new Dimensions(2160, 4096)];
    yield 'a tall picture with wide pixels' => [[...self::PICTURE, 'width' => 2160, 'height' => 8192, 'sample_aspect_ratio' => '2:1'], new Dimensions(4320, 8192)];
    yield 'a picture that narrow pixels make too large' => [[...self::PICTURE, 'width' => 2160, 'height' => 8192, 'sample_aspect_ratio' => '1:2'], new Dimensions(2160, 8192)];
    yield 'an 8K picture with wide pixels' => [[...self::PICTURE, 'width' => 7680, 'height' => 4320, 'sample_aspect_ratio' => '4:3'], new Dimensions(10240, 4320)];
    yield 'a picture that narrow pixels give too many pixels' => [[...self::PICTURE, 'width' => 16383, 'height' => 4095, 'sample_aspect_ratio' => '1:4'], new Dimensions(16383, 4095)];
    yield 'a picture that wide pixels give too many pixels' => [[...self::PICTURE, 'width' => 4095, 'height' => 16383, 'sample_aspect_ratio' => '4:1'], new Dimensions(4095, 16383)];
  }

  /**
   * @param array<string, mixed> $picture
   */
  #[Test]
  #[DataProvider('pictures')]
  public function aPictureHasTheSizeItIsDisplayedIn(array $picture, Dimensions $expected): void {
    $this->answer([$picture]);

    self::assertEquals($expected, new Ffprobe()->dimensions(new File(__FILE__)));
  }

  #[Test]
  public function aFileWithoutAPictureHasNoVideoStream(): void {
    $this->answer([]);

    $this->expectException(NoVideoStreamException::class);

    new Ffprobe()->dimensions(new File(__FILE__));
  }

  #[Test]
  public function soundWithCoverArtOnlyHasNoVideoStream(): void {
    $this->expectException(NoVideoStreamException::class);

    new Ffprobe()->dimensions(new File(Sample::path('album.mp4')));
  }

  #[Test]
  public function coverArtIsNotThePicture(): void {
    $bytes = (string) \file_get_contents(Sample::path('covered.mp4'));
    $tracks = (int) \strpos($bytes, 'moov') + 4;
    $cover = (int) \strpos($bytes, 'udta', $tracks) - 4;
    $leading = $this->directory . '/leading.mp4';
    \file_put_contents($leading, \substr($bytes, 0, $tracks) . \substr($bytes, $cover) . \substr($bytes, $tracks, $cover - $tracks));

    self::assertEquals(new Dimensions(96, 64), new Ffprobe()->dimensions(new File(Sample::path('covered.mp4'))));
    self::assertEquals(new Dimensions(96, 64), new Ffprobe()->dimensions(new File($leading)));
  }

  #[Test]
  #[TestWith(['1.500000', 1.5])]
  #[TestWith(['0.000000', 0.0])]
  public function theLengthIsTheOneInTheHeader(string $header, float $expected): void {
    $this->answer([self::PICTURE], $header);

    self::assertSame($expected, new Ffprobe()->duration(new File(__FILE__)));
  }

  #[Test]
  #[TestWith(["printf '0.000,0.040\\n0.080,0.040\\n0.040,0.040\\n'", 0.12])]
  #[TestWith(["printf '0.000,0.040\\n0.040,N/A\\n'", 0.04])]
  public function aLengthMissingInTheHeaderIsTheEndOfTheLastPacket(string $packets, float $expected): void {
    $this->answer([self::PICTURE], 'N/A', $packets);

    self::assertEqualsWithDelta($expected, new Ffprobe()->duration(new File(__FILE__)), 0.0001);
  }

  #[Test]
  #[TestWith(['', "printf 'N/A,0.040\\n'"])]
  #[TestWith(['N/A', "printf 'N/A,0.040\\n'"])]
  #[TestWith(['N/A', ':'])]
  #[TestWith(['-1.500000', ':'], 'a negative length')]
  public function aLengthThatIsUnknownOrNegativeIsUnreadable(string $header, string $packets): void {
    $this->answer([self::PICTURE], $header, $packets);

    $this->expectException(UnreadableVideoException::class);

    new Ffprobe()->duration(new File(__FILE__));
  }
}
