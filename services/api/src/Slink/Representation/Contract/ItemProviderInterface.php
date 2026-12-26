<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

use Slink\Collection\Domain\Enum\ItemType;
use Slink\Representation\Contract\ProviderInterface;

interface ItemProviderInterface extends ProviderInterface {
  public function supportsItemType(ItemType $type): bool;
}
