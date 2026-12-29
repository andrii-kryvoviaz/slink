<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Event;

final readonly class CollectionsWereChanged {
  /**
   * @param list<string> $ids
   */
  public function __construct(
    public array $ids,
  ) {
  }
}
