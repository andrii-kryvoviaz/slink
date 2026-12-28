<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Service;

use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
use Symfony\Component\HttpFoundation\File\File;

interface ImageConversionResolverInterface {
  public function converts(File $file, Format $format): bool;

  public function target(): ImageFormat;
}
