<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

use Slink\Shared\Application\Http\Item;

interface ProcessorInterface {
  /**
   * @param array<object> $entities
   * @return iterable<Item>
   */
  public function many(array $entities, ContextInterface $context): iterable;

  public function one(object $entity, ContextInterface $context): Item;
}
