<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Representation\Contract\ProviderInterface;

interface ItemProviderInterface extends ProviderInterface {
  public function supportsItemType(ResourceType $type): bool;
}
