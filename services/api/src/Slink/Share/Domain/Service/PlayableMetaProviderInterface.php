<?php

declare(strict_types=1);

namespace Slink\Share\Domain\Service;

use Slink\Resource\Domain\Enum\ResourceAccess;

interface PlayableMetaProviderInterface extends ShareableMetaProviderInterface {
  public function plays(string $extension): bool;

  public function previews(string $extension): bool;

  public function reveals(): ResourceAccess;
}
