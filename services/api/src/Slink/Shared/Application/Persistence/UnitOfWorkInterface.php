<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Persistence;

interface UnitOfWorkInterface {
  /**
   * @template T
   * @param callable(): T $work
   * @return T
   * @throws RolledBackException
   */
  public function commit(callable $work): mixed;
}
