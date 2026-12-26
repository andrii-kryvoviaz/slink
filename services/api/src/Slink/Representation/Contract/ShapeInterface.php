<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

use Slink\Representation\Shape\Options;

interface ShapeInterface {
  /**
   * @param list<string> $ids
   * @return array<string, array<string, mixed>>
   */
  public function shapes(array $ids, Options $options): array;
}
