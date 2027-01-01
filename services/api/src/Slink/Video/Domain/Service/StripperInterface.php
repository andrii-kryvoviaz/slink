<?php

declare(strict_types=1);

namespace Slink\Video\Domain\Service;

use Slink\Media\Domain\Format\VideoFormat;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Video\Domain\Exception\UnreadableVideoException;

interface StripperInterface {
  /**
   * @throws UnreadableVideoException
   */
  public function strip(string $path, VideoFormat $format): Checksum;
}
