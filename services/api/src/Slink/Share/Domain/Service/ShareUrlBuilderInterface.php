<?php

declare(strict_types=1);

namespace Slink\Share\Domain\Service;

use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Domain\ValueObject\Variant;

interface ShareUrlBuilderInterface {
  public function buildTargetPath(string $mediaId, string $fileName, Variant $variant): TargetPath;
}
