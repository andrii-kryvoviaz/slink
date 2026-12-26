<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Slink\Media\Application\Command\BatchReassignMedia\Operation\BatchReassignOperationInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Batch\Reason;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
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
    $userID = ID::fromString($userId);
    $processed = [];
    $failed = [];

    $allOperations = iterator_to_array($this->operations);

    foreach ($command->getImageIds() as $mediaId) {
      try {
        $id = ID::fromString($mediaId);
        $media = $this->mediaStore->get($id);

        if (!$this->access->isGranted(ResourceAccess::Edit, $media->resource())) {
          throw new ForbiddenException();
        }

        foreach ($allOperations as $operation) {
          if ($operation->supports($command, $mediaId)) {
            $operation->apply($media, $command, $mediaId, $userID);
          }
        }

        $this->mediaStore->store($media);
        $this->entityManager->flush();

        $processed[] = $mediaId;
      } catch (OptimisticLockException|UniqueConstraintViolationException $e) {
        throw $e;
      } catch (\Throwable $e) {
        $reason = Reason::of($e);

        if ($reason === Reason::Failed) {
          $this->logger->error('Failed to reassign an image of a batch', ['id' => $mediaId, 'exception' => $e]);
        }

        $failed[$mediaId] = $reason;

        $this->recoverEntityManager();
      }
    }

    return new Outcome($processed, $failed);
  }

  private function recoverEntityManager(): void {
    if ($this->entityManager->isOpen()) {
      $this->entityManager->clear();

      return;
    }

    $this->managerRegistry->resetManager();
  }
}
