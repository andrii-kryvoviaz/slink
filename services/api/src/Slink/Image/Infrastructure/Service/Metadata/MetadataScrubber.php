<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service\Metadata;

use Slink\Media\Domain\Format\ImageFormat;

interface MetadataScrubber {
  public function format(): ImageFormat;

  public function scrub(BinaryFile $source, BinaryFile $target, ?int $orientation): void;
}
