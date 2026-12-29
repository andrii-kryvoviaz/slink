<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Service;

use Slink\Shared\Domain\ValueObject\ID;

interface VisibilityInterface {
  public function isPublic(ID $resource): bool;

  /**
   * @param list<string> $ids
   * @return list<string>
   */
  public function among(array $ids): array;
}
