<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\Policy;

use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Policy\FormatPolicy;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Upload;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Tests\Support\MemoryProvider;

final class FormatPolicyTest extends TestCase {
  #[Test]
  public function itAllowsTheFormatsOfTheSettings(): void {
    self::assertSame(
      [ImageFormat::PNG, ImageFormat::JPEG],
      $this->policy(['media.allowedFormats' => 'png,jpeg'])->allowed(),
    );
  }

  #[Test]
  public function everyFamilyReadsItsOwnSetting(): void {
    self::assertSame(
      [ImageFormat::PNG, VideoFormat::MP4],
      $this->policy(['media.allowedFormats' => 'png', 'media.allowedVideoFormats' => 'mp4'])->allowed(),
    );
    self::assertSame(
      [ImageFormat::PNG],
      $this->policy(['media.allowedFormats' => 'png,mp4', 'media.allowedVideoFormats' => 'jpeg'])->allowed(),
    );
  }

  #[Test]
  #[DoesNotPerformAssertions]
  public function itAcceptsAnAllowedFormat(): void {
    $this->policy(['media.allowedFormats' => 'png'])->check(new Upload(ImageFormat::PNG, 'image/png', 1024));
  }

  #[Test]
  public function itRefusesAFormatOutsideTheAllowedOnes(): void {
    $this->expectException(UnsupportedMediaTypeException::class);
    $this->expectExceptionMessage('The mime type "image/jpg" is not supported.');

    $this->policy(['media.allowedFormats' => 'png'])->check(new Upload(ImageFormat::JPEG, 'image/jpg', 1024));
  }

  /**
   * @param array<string, string> $settings
   */
  private function policy(array $settings): FormatPolicy {
    $analyzer = fn (): MediaAnalyzerInterface => $this->createStub(MediaAnalyzerInterface::class);
    $formats = new KnownFormats(new ServiceLocator([ImageFormat::class => $analyzer, VideoFormat::class => $analyzer]));

    return new FormatPolicy($formats, new MemoryProvider($settings));
  }
}
