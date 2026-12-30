<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Exception\UnreadableImageException;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;

final class ImageTest extends TestCase {
  /**
   * @param array<string, int> $facts
   */
  #[Test]
  #[TestWith([ImageFormat::PNG, new Dimensions(8, 6), ['width' => 8, 'height' => 6]])]
  #[TestWith([ImageFormat::SVG, new Dimensions(8, 6), ['width' => 8, 'height' => 6]])]
  #[TestWith([ImageFormat::SVG, null, ['width' => 0, 'height' => 0]])]
  public function anImageTellsItsSize(ImageFormat $format, ?Dimensions $dimensions, array $facts): void {
    self::assertSame($facts, Image::of($format, $dimensions)->facts());
  }

  #[Test]
  public function anImageThatIsNotScalableNeedsItsSize(): void {
    $this->expectException(UnreadableImageException::class);

    Image::of(ImageFormat::PNG, null);
  }
}
