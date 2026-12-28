<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchDeleteMedia;

use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Batch\Reason;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class BatchDeleteMediaHandler implements CommandHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private ManagerRegistry $managerRegistry,
    private AuthorizationCheckerInterface $access,
    private LoggerInterface $logger,
  ) {}

  public function __invoke(
    BatchDeleteMediaCommand $command,
    string $userId,
  ): Outcome {
    return $this->delete(array_values(array_unique($command->mediaIds())), $command->preserveOnDisk());
  }

  /**
   * @param list<string> $ids
   * @param array<string, Reason> $broken
   */
  private function delete(array $ids, bool $preserveOnDisk, array $broken = []): Outcome {
    $found = $this->mediaStore->getByIds($ids);
    $processed = [];
    $failed = [];

    foreach ($ids as $id) {
      if (isset($broken[$id])) {
        $failed[$id] = $broken[$id];
        continue;
      }

      if (!$found->has($id)) {
        $failed[$id] = Reason::NotFound;
        continue;
      }

      /** @var Media $media */
      $media = $found->get($id);

      if (!$this->access->isGranted(ResourceAccess::Delete, $media->resource())) {
        $failed[$id] = Reason::Forbidden;
        continue;
      }

      try {
        $media->delete($preserveOnDisk);
        $this->mediaStore->store($media);
      } catch (\Throwable $e) {
        $reason = Reason::of($e);

        if ($reason === Reason::Failed) {
          $this->logger->error('Failed to delete an image of a batch', ['id' => $id, 'exception' => $e]);
        }

        $this->managerRegistry->resetManager();

        return $this->delete($ids, $preserveOnDisk, [...$broken, $id => $reason]);
      }

      $processed[] = $id;
    }

    return new Outcome($processed, $failed);
  }
}
