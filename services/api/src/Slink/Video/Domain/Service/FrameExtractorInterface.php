<?php

declare(strict_types=1);

namespace Slink\Video\Domain\Service;

use Slink\Video\Domain\Exception\UnextractablePosterException;
use Symfony\Component\HttpFoundation\File\File;

interface FrameExtractorInterface {
  /**
   * @param string $target path that receives the upright frame as PNG
   * @param float|null $moment seconds around which a typical frame is picked, the first frame when null
   * @return bool false when there is no picture
   *
   * @throws UnextractablePosterException
   */
  public function extract(File $file, string $target, ?float $moment = null): bool;
}
