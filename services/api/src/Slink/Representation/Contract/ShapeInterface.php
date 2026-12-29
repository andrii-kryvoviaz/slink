<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Representation\Shape\Options;

interface ShapeInterface {
  /**
   * @param list<string> $ids
   * @param list<string> $publicIds
   * @return array<string, array<string, mixed>>
   */
  public function shapes(array $ids, array $publicIds, Audience $audience, Options $options = new Options()): array;
}
