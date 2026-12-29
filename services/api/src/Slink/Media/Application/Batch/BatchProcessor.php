<?php

declare(strict_types=1);

namespace Slink\Media\Application\Batch;

use Psr\Log\LoggerInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Batch\Reason;
use Slink\Shared\Application\Persistence\RolledBackException;
use Slink\Shared\Application\Persistence\UnitOfWorkInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Throwable;

final readonly class BatchProcessor {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private AuthorizationCheckerInterface $access,
    private UnitOfWorkInterface $unitOfWork,
    private LoggerInterface $logger,
  ) {
  }

  /**
   * @template T of BatchCommandInterface
   * @param T $command
   * @param BatchOperationInterface<T> $operation
   * @throws Throwable
   */
  public function process(BatchCommandInterface $command, BatchOperationInterface $operation): Outcome {
    $ids = array_values(array_unique($command->ids()));

    try {
      return $this->attempt($ids, $command, $operation);
    } catch (RolledBackException) {
      return $this->separately($ids, $command, $operation);
    }
  }

  /**
   * @template T of BatchCommandInterface
   * @param list<string> $ids
   * @param T $command
   * @param BatchOperationInterface<T> $operation
   * @throws Throwable
   */
  private function separately(array $ids, BatchCommandInterface $command, BatchOperationInterface $operation): Outcome {
    $outcome = new Outcome([], []);

    foreach ($ids as $id) {
      try {
        $outcome = $outcome->merge($this->attempt([$id], $command, $operation));
      } catch (RolledBackException $failure) {
        $outcome = $outcome->merge($this->fail($id, $failure->cause));
      }
    }

    return $outcome;
  }

  /**
   * @template T of BatchCommandInterface
   * @param list<string> $ids
   * @param T $command
   * @param BatchOperationInterface<T> $operation
   * @throws RolledBackException
   * @throws Throwable
   */
  private function attempt(array $ids, BatchCommandInterface $command, BatchOperationInterface $operation): Outcome {
    try {
      return $this->unitOfWork->commit(fn (): Outcome => $this->run($ids, $command, $operation));
    } catch (RolledBackException $failure) {
      if ($failure->cause instanceof RefusedException) {
        throw $failure->cause->cause;
      }

      throw $failure;
    }
  }

  /**
   * @template T of BatchCommandInterface
   * @param list<string> $ids
   * @param T $command
   * @param BatchOperationInterface<T> $operation
   */
  private function run(array $ids, BatchCommandInterface $command, BatchOperationInterface $operation): Outcome {
    $found = $this->mediaStore->getByIds($ids);
    $allowed = [];
    $refused = [];

    foreach ($ids as $id) {
      if (!$found->has($id)) {
        $refused[$id] = Reason::NotFound;
        continue;
      }

      /** @var Media $media */
      $media = $found->get($id);

      if (!$this->access->isGranted($operation->access(), $media->resource())) {
        $refused[$id] = Reason::Forbidden;
        continue;
      }

      $allowed[$id] = $media;
    }

    $operation->apply($allowed, $command);

    foreach ($allowed as $media) {
      $this->mediaStore->store($media);
    }

    return new Outcome(array_keys($allowed), $refused);
  }

  private function fail(string $id, Throwable $cause): Outcome {
    $reason = Reason::of($cause);

    if ($reason === Reason::Failed) {
      $this->logger->error('Failed to process an image of a batch', ['id' => $id, 'exception' => $cause]);
    }

    return new Outcome([], [$id => $reason]);
  }
}
