<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Slink\Media\Application\Command\BatchReassignMedia\Operation\BatchReassignOperationInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Batch\Reason;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class BatchReassignMediaHandler implements CommandHandlerInterface {
  /**
   * @param iterable<BatchReassignOperationInterface> $operations
   */
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private EntityManagerInterface $entityManager,
    private ManagerRegistry $managerRegistry,
    #[AutowireIterator('batch_reassign.operation')]
    private iterable $operations,
    private AuthorizationCheckerInterface $access,
    private LoggerInterface $logger,
  ) {}

  public function __invoke(
    BatchReassignMediaCommand $command,
    string $userId,
  ): Outcome {
    $ids = array_map(strval(...), array_values($command->getImageIds()));
    $ownerId = ID::fromString($userId);

    try {
      return $this->reassign($command, $ids, $ownerId);
    } catch (OptimisticLockException|UniqueConstraintViolationException $e) {
      throw $e;
    } catch (\Throwable) {
      $this->recoverEntityManager();
    }

    return $this->separately($command, $ids, $ownerId);
  }

  /**
   * @param list<string> $ids
   */
  private function reassign(BatchReassignMediaCommand $command, array $ids, ID $userId): Outcome {
    $found = $this->mediaStore->getByIds($ids);
    $media = [];
    $failed = [];

    foreach ($ids as $id) {
      if (!$found->has($id)) {
        $failed[$id] = Reason::NotFound;
        continue;
      }

      /** @var Media $item */
      $item = $found->get($id);

      if (!$this->access->isGranted(ResourceAccess::Edit, $item->resource())) {
        $failed[$id] = Reason::Forbidden;
        continue;
      }

      $media[$id] = $item;
    }

    foreach ($this->operations as $operation) {
      $operation->apply($command, $media, $userId);
    }

    foreach ($media as $item) {
      $this->mediaStore->store($item);
    }

    $this->entityManager->flush();

    return new Outcome(array_keys($media), $failed);
  }

  /**
   * @param list<string> $ids
   */
  private function separately(BatchReassignMediaCommand $command, array $ids, ID $userId): Outcome {
    $outcome = new Outcome([], []);

    foreach ($ids as $id) {
      try {
        $outcome = $outcome->merge($this->reassign($command, [$id], $userId));
      } catch (OptimisticLockException|UniqueConstraintViolationException $e) {
        throw $e;
      } catch (\Throwable $e) {
        $reason = Reason::of($e);

        if ($reason === Reason::Failed) {
          $this->logger->error('Failed to reassign an image of a batch', ['id' => $id, 'exception' => $e]);
        }

        $outcome = $outcome->merge(new Outcome([], [$id => $reason]));
        $this->recoverEntityManager();
      }
    }

    return $outcome;
  }

  private function recoverEntityManager(): void {
    if ($this->entityManager->isOpen()) {
      $this->entityManager->clear();

      return;
    }

    $this->managerRegistry->resetManager();
  }
}
