<?php

declare(strict_types=1);

namespace Tests\Traits;

use Slink\Shared\Application\Persistence\TransactionInterface;

trait TransactionTrait {
  private function transaction(): TransactionInterface {
    $transaction = $this->createStub(TransactionInterface::class);
    $transaction->method('run')->willReturnCallback(static fn (callable $work): mixed => $work());

    return $transaction;
  }
}
