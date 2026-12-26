<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchDeleteMedia;

use Psr\Log\LoggerInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Batch\Reason;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class BatchDeleteMediaHandler implements CommandHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private AuthorizationCheckerInterface $access,
    private LoggerInterface $logger,
  ) {}

  public function __invoke(
    BatchDeleteMediaCommand $command,
    string $userId,
  ): Outcome {
    $processed = [];
    $failed = [];

    foreach (array_unique($command->mediaIds()) as $mediaId) {
      try {
        $id = ID::fromString($mediaId);
        $media = $this->mediaStore->get($id);

        if (!$this->access->isGranted(ResourceAccess::Delete, $media->resource())) {
          throw new ForbiddenException();
        }

        $media->delete($command->preserveOnDisk());
        $this->mediaStore->store($media);

        $processed[] = $mediaId;
      } catch (\Throwable $e) {
        $reason = Reason::of($e);

        if ($reason === Reason::Failed) {
          $this->logger->error('Failed to delete an image of a batch', ['id' => $mediaId, 'exception' => $e]);
        }

        $failed[$mediaId] = $reason;
      }
    }

    return new Outcome($processed, $failed);
  }
}
