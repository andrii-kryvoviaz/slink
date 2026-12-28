<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject;

use Slink\Media\Domain\Format\ImageFormat;

final readonly class ImageConversionOptions {
  public function __construct(
    public ImageFormat $format,
    public ?int $quality = null,
    public bool $stripMetadata = true,
  ) {}
}
