<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Service;

use Slink\Media\Domain\Format\Format;
use Slink\Shared\Domain\FileSystem\Storage\Key;

interface MediaInspectorInterface {
  public function isAnimated(Key $key, Format $format): bool;
}
