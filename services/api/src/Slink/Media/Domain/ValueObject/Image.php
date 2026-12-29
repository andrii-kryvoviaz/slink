<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Resource\Domain\Enum\ResourceType;

final readonly class Image implements Kind {
  public function __construct(
    private int $width,
    private int $height,
  ) {
  }

  public function type(): ResourceType {
    return ResourceType::Image;
  }

  public function preview(string $file): string {
    return $file;
  }

  public function facts(): array {
    return ['width' => $this->width, 'height' => $this->height];
  }
}
