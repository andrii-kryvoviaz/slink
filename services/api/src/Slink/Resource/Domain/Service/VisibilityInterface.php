<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Service;

use Slink\Shared\Domain\ValueObject\ID;

interface VisibilityInterface {
  public function isPublic(ID $resource): bool;

  public function listed(string $resource): string;

  /**
   * @param array<string, mixed> $changes
   */
  public function toggled(array $changes): bool;

  public function withdraw(ID $resource): bool;
}
