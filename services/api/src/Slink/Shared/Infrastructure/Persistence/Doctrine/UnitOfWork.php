<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;
use Slink\Shared\Application\Persistence\RolledBackException;
use Slink\Shared\Application\Persistence\UnitOfWorkInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Throwable;

#[AsAlias(UnitOfWorkInterface::class)]
final readonly class UnitOfWork implements UnitOfWorkInterface {
  public function __construct(
    private EntityManagerInterface $entityManager,
    private ManagerRegistry $registry,
  ) {
  }

  /**
   * @throws OptimisticLockException
   * @throws UniqueConstraintViolationException
   */
  public function commit(callable $work): mixed {
    try {
      $result = $work();
      $this->entityManager->wrapInTransaction(static fn (): null => null);

      return $result;
    } catch (OptimisticLockException|UniqueConstraintViolationException $conflict) {
      throw $conflict;
    } catch (Throwable $failure) {
      $this->registry->resetManager();

      throw new RolledBackException($failure);
    }
  }
}
