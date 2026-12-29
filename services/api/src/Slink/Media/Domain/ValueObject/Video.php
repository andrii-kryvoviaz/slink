<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Media\Domain\Format\ImageFormat;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class Video implements Kind {
  public function __construct(
    private Dimensions $dimensions,
    private float $duration,
  ) {
  }

  public function type(): ResourceType {
    return ResourceType::Video;
  }

  public function preview(string $file): string {
    return pathinfo($file, PATHINFO_FILENAME) . '.' . ImageFormat::WebP->value;
  }

  public function facts(): array {
    return [
      'width' => $this->dimensions->getWidth(),
      'height' => $this->dimensions->getHeight(),
      'duration' => $this->duration,
    ];
  }
}
