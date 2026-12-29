<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Persistence;

interface TransactionInterface {
  /**
   * @template T
   * @param callable(): T $work
   * @return T
   */
  public function run(callable $work): mixed;
}
