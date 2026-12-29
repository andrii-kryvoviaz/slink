<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\ORM\EntityManagerInterface;
use Pdo\Sqlite;
use Slink\Shared\Application\Persistence\TransactionInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Throwable;

#[AsAlias(TransactionInterface::class)]
final readonly class Transaction implements TransactionInterface {
  public function __construct(
    private EntityManagerInterface $entityManager,
  ) {
  }

  public function run(callable $work): mixed {
    $connection = $this->entityManager->getConnection();
    $native = $connection->getNativeConnection();

    if (!$native instanceof Sqlite) {
      return $this->commit($connection, $work);
    }

    $mode = $native->getAttribute(Sqlite::ATTR_TRANSACTION_MODE);
    $native->setAttribute(Sqlite::ATTR_TRANSACTION_MODE, Sqlite::TRANSACTION_MODE_IMMEDIATE);

    try {
      return $this->commit($connection, $work);
    } catch (LockWaitTimeoutException $timeout) {
      $connection->close();

      throw $timeout;
    } finally {
      $native->setAttribute(Sqlite::ATTR_TRANSACTION_MODE, $mode);
    }
  }

  /**
   * @template T
   * @param callable(): T $work
   * @return T
   */
  private function commit(Connection $connection, callable $work): mixed {
    try {
      return $connection->transactional(function () use ($work): mixed {
        $result = $work();
        $this->entityManager->flush();

        return $result;
      });
    } catch (Throwable $failure) {
      $this->entityManager->clear();

      throw $failure;
    }
  }
}
