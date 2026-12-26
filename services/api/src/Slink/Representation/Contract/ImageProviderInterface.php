<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ProviderInterface;

interface ImageProviderInterface extends ProviderInterface {
  public function supports(ContextInterface $context): bool;

  /**
   * @return array<string, mixed>
   */
  public function fetch(ContextInterface $context): array;
}
