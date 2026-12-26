<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchDeleteMedia;

use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class BatchDeleteMediaHandler implements CommandHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private AuthorizationCheckerInterface $access,
  ) {}

  public function __invoke(
    BatchDeleteMediaCommand $command,
    string $userId,
  ): BatchDeleteMediaResult {
    $deleted = [];
    $failed = [];

    foreach (array_unique($command->imageIds()) as $mediaId) {
      try {
        $id = ID::fromString($mediaId);
        $media = $this->mediaStore->get($id);

        if (!$this->access->isGranted(ResourceAccess::Delete, $media->resource())) {
          throw new ForbiddenException();
        }

        $media->delete($command->preserveOnDisk());
        $this->mediaStore->store($media);

        $deleted[] = $mediaId;
      } catch (\Throwable $e) {
        $failed[] = ['id' => $mediaId, 'reason' => $e->getMessage()];
      }
    }

    return new BatchDeleteMediaResult($deleted, $failed);
  }
}
