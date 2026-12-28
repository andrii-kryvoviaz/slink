<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service;

use Jcupitt\Vips\Exception;
use Jcupitt\Vips\Image as VipsImage;
use Slink\Media\Domain\Format\ImageFormat;

final class VipsFormatAdapter {
  private const string QUALITY_PARAM = 'Q';
  private const int DEFAULT_ANIMATION_DELAY = 100;
  private const int DEFAULT_ANIMATION_LOOP = 0;

  /** @var array<string, ImageFormat> */
  private const array VIPS_LOADER_MAPPING = [
    'jpegload' => ImageFormat::JPEG,
    'jpegload_buffer' => ImageFormat::JPEG,
    'pngload' => ImageFormat::PNG,
    'pngload_buffer' => ImageFormat::PNG,
    'gifload' => ImageFormat::GIF,
    'gifload_buffer' => ImageFormat::GIF,
    'webpload' => ImageFormat::WebP,
    'webpload_buffer' => ImageFormat::WebP,
    'heifload' => ImageFormat::AVIF,
    'heifload_buffer' => ImageFormat::AVIF,
    'tiffload' => ImageFormat::TIFF,
    'tiffload_buffer' => ImageFormat::TIFF,
    'ppmload' => ImageFormat::BMP,
    'ppmload_buffer' => ImageFormat::BMP,
  ];

  /**
   * @return array<string, int>
   */
  public function buildFormatOptions(ImageFormat $format, ?int $quality): array {
    if ($quality === null) {
      return [];
    }

    return match ($format) {
      ImageFormat::JPEG, ImageFormat::WebP, ImageFormat::AVIF, ImageFormat::TIFF => [self::QUALITY_PARAM => $quality],
      default => [],
    };
  }

  public function detectFormatFromLoader(string $loader): ImageFormat {
    return self::VIPS_LOADER_MAPPING[$loader] ?? ImageFormat::JPEG;
  }

  public function getBufferFormat(ImageFormat $format): string {
    return '.' . $format->value;
  }

  /**
   * @return array<int, int>
   */
  public function getDefaultAnimationDelays(int $frameCount): array {
    return array_fill(0, $frameCount, self::DEFAULT_ANIMATION_DELAY);
  }

  public function getDefaultAnimationLoop(): int {
    return self::DEFAULT_ANIMATION_LOOP;
  }

  /**
   * @return array<string, mixed>|null
   */
  public function animation(ImageFormat $format, ?int $quality): ?array {
    return match ($format) {
      ImageFormat::GIF => ['dither' => 1.0, 'effort' => 5],
      ImageFormat::WebP => [self::QUALITY_PARAM => $quality ?? 75, 'lossless' => false, 'effort' => 4],
      default => null,
    };
  }

  /**
   * @param array<string, mixed> $options
   * @throws Exception
   */
  public function writeToBuffer(VipsImage $image, ImageFormat $format, array $options = []): string {
    return $image->writeToBuffer($this->getBufferFormat($format), $options);
  }

  /**
   * @param array<string, mixed> $options
   * @throws Exception
   */
  public function writeToFile(VipsImage $image, string $targetPath, array $options = []): void {
    $image->writeToFile($targetPath, $options);
  }
}
