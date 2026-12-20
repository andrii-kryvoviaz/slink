<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Service;

use Slink\Image\Domain\ValueObject\ImageOptions;

interface ImageRetrievalInterface {
  public function getImage(ImageOptions $image): ?string;
}
