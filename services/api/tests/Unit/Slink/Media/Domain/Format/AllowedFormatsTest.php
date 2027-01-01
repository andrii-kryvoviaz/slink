<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\Format;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Format\AllowedFormats;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\VideoFormat;

final class AllowedFormatsTest extends TestCase {
  private const array BITS = [
    'png' => 1,
    'jpeg' => 2,
    'gif' => 4,
    'webp' => 8,
    'avif' => 16,
    'svg' => 32,
    'bmp' => 64,
    'ico' => 128,
    'tga' => 256,
    'heic' => 512,
    'tiff' => 1024,
  ];

  #[Test]
  public function everyOldNumberAllowsTheFormatsItAllowedBefore(): void {
    foreach (\range(0, 2047) as $number) {
      $expected = \array_keys(\array_filter(self::BITS, static fn (int $bit): bool => ($number & $bit) !== 0));

      self::assertSame($expected, $this->allowed((string) $number), (string) $number);
    }
  }

  #[Test]
  #[TestWith(['-1'])]
  #[TestWith(['all'])]
  public function everythingIsAllowedIncludingFormatsThatCameLater(string $value): void {
    self::assertSame(\array_keys(self::BITS), $this->allowed($value));
    self::assertSame(VideoFormat::cases(), VideoFormat::allowedBy(AllowedFormats::of($value)));
    self::assertSame('all', AllowedFormats::of($value)->toString());
  }

  #[Test]
  public function anOldNumberNeverAllowsAFormatWithoutAReference(): void {
    self::assertSame([], VideoFormat::allowedBy(AllowedFormats::of('2047')));
  }

  #[Test]
  public function unknownBitsAreIgnored(): void {
    self::assertSame(['png'], $this->allowed((string) (1 << 30 | 1)));
  }

  #[Test]
  public function namesAllowExactlyTheFormatsTheyName(): void {
    self::assertSame(['png', 'webp'], $this->allowed('webp,png'));
    self::assertSame([], $this->allowed(''));
    self::assertSame([VideoFormat::MP4], VideoFormat::allowedBy(AllowedFormats::of('png,mp4')));
    self::assertSame([VideoFormat::MP4, VideoFormat::MKV], VideoFormat::allowedBy(AllowedFormats::of('mkv,mp4')));
  }

  /**
   * @return list<string>
   */
  private function allowed(string $value): array {
    return \array_map(
      static fn (ImageFormat $format): string => $format->value,
      ImageFormat::allowedBy(AllowedFormats::of($value)),
    );
  }
}
