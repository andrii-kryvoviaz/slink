<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Lock;

interface LocksInterface {
  public function hold(string $name): void;
}
