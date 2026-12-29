<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service\Upload;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageConversionResolver;
use Slink\Image\Application\Service\Upload\Stage\ExifStrippingStage;
use Slink\Image\Application\Service\Upload\Stage\FormatConversionStage;
use Slink\Image\Application\Service\Upload\Stage\ResolveExifPolicyStage;
use Slink\Image\Application\Service\Upload\Stage\SanitizationStage;
use Slink\Image\Domain\Service\ImageFileTransformerInterface;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Media\Domain\Format\ImageFormat;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\VideoFormat;
use Tests\Support\MemoryProvider;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

#[Group('sc-1228')]
final class ImageStageTypesTest extends TestCase {
  use UploadContextFactoryTrait;

  /**
   * @return iterable<string, array{class-string<UploadStageInterface>, ImageFormat}>
   */
  public static function stages(): iterable {
    yield 'exif policy' => [ResolveExifPolicyStage::class, ImageFormat::JPEG];
    yield 'sanitization' => [SanitizationStage::class, ImageFormat::SVG];
    yield 'conversion' => [FormatConversionStage::class, ImageFormat::HEIC];
    yield 'stripping' => [ExifStrippingStage::class, ImageFormat::JPEG];
  }

  /**
   * @param class-string<UploadStageInterface> $class
   */
  #[Test]
  #[DataProvider('stages')]
  public function anImageStageAppliesToImagesOnly(string $class, ImageFormat $format): void {
    $file = $this->createStub(File::class);
    $stage = $this->stage($class);

    self::assertTrue($stage->appliesTo($this->contextWithStripExifMetadata($file, true, $format)));
    self::assertFalse($stage->appliesTo($this->contextWithStripExifMetadata($file, true, VideoFormat::MP4)));
  }

  /**
   * @param class-string<UploadStageInterface> $class
   */
  private function stage(string $class): UploadStageInterface {
    $transformer = $this->createStub(ImageFileTransformerInterface::class);

    return match ($class) {
      SanitizationStage::class => new SanitizationStage($this->createStub(ImageSanitizerInterface::class)),
      FormatConversionStage::class => new FormatConversionStage(
        new ImageConversionResolver($this->createStub(ImageInspectorInterface::class), new MemoryProvider([])),
        $transformer,
      ),
      ExifStrippingStage::class => new ExifStrippingStage($transformer),
      default => new \ReflectionClass($class)->newInstanceWithoutConstructor(),
    };
  }
}
