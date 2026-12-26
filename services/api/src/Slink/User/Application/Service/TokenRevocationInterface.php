<?php

declare(strict_types=1);

namespace Slink\User\Application\Service;

interface TokenRevocationInterface {
  public function version(string $uuid): int;
  public function isRevoked(string $uuid, mixed $version): bool;
  public function isSessionRevoked(): bool;
}
