<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\Format;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class KnownFormatsTest extends TestCase {
  private KnownFormats $formats;

  protected function setUp(): void {
    $analyzer = fn (): MediaAnalyzerInterface => $this->createStub(MediaAnalyzerInterface::class);

    $this->formats = new KnownFormats(new ServiceLocator([
      ImageFormat::class => $analyzer,
      VideoFormat::class => $analyzer,
    ]));
  }

  #[Test]
  public function itKnowsTheFamilyOfEveryAnalyzer(): void {
    self::assertSame([ImageFormat::class, VideoFormat::class], $this->formats->families());
  }

  #[Test]
  public function itFindsAFormatByItsMimeType(): void {
    self::assertSame(ImageFormat::JPEG, $this->formats->ofMime('image/jpeg'));
    self::assertSame(ImageFormat::JPEG, $this->formats->ofMime('image/jpg'));
    self::assertSame(ImageFormat::PNG, $this->formats->ofMime('image/png'));
    self::assertSame(VideoFormat::MP4, $this->formats->ofMime('video/mp4'));
    self::assertSame(VideoFormat::MP4, $this->formats->ofMime('video/x-m4v'));
    self::assertSame(VideoFormat::MKV, $this->formats->ofMime('video/x-matroska'));
    self::assertSame(VideoFormat::MKV, $this->formats->ofMime('video/matroska'));
  }

  #[Test]
  public function itKnowsOnlyTheFormatsOfItsAnalyzers(): void {
    $formats = new KnownFormats(new ServiceLocator([
      ImageFormat::class => fn (): MediaAnalyzerInterface => $this->createStub(MediaAnalyzerInterface::class),
    ]));

    self::assertSame([ImageFormat::class], $formats->families());

    $this->expectException(UnsupportedMediaTypeException::class);

    $formats->ofMime('video/mp4');
  }

  #[Test]
  #[TestWith(['application/zip'])]
  #[TestWith([null])]
  public function itRejectsAnUnknownType(?string $mimeType): void {
    $this->expectException(UnsupportedMediaTypeException::class);

    $this->formats->ofMime($mimeType);
  }
}
