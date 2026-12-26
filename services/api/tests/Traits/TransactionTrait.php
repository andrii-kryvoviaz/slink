<?php

declare(strict_types=1);

namespace Tests\Traits;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

trait TransactionTrait {
  private function entityManager(): EntityManagerInterface {
    $connection = $this->createStub(Connection::class);
    $connection->method('transactional')->willReturnCallback(static fn (\Closure $work): mixed => $work($connection));

    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getConnection')->willReturn($connection);

    return $entityManager;
  }
}
