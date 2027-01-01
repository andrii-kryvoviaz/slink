<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Service;

use Slink\Image\Domain\ValueObject\AnimatedImageInfo;
use Slink\Media\Domain\ValueObject\Dimensions;

interface ImageInspectorInterface {
  public function getAnimatedImageInfo(string $content): AnimatedImageInfo;

  public function dimensions(string $path): ?Dimensions;
}
