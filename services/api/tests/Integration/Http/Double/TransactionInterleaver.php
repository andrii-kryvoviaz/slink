<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Shared\Application\Persistence\TransactionInterface;

final class TransactionInterleaver implements TransactionInterface {
  private ?\Closure $write = null;

  public function __construct(private readonly TransactionInterface $transaction) {
  }

  public function before(\Closure $write): void {
    $this->write = $write;
  }

  public function hasRun(): bool {
    return $this->write === null;
  }

  #[\Override]
  public function run(callable $work): mixed {
    $write = $this->write;
    $this->write = null;

    if ($write !== null) {
      $write();
    }

    return $this->transaction->run($work);
  }
}
