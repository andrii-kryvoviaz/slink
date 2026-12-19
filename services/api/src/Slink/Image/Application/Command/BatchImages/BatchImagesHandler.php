<?php

declare(strict_types=1);

namespace Slink\Image\Application\Command\BatchImages;

use Slink\Image\Application\Command\BatchImages\Operation\BatchImageOperationInterface;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Application\Command\Conflict;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class BatchImagesHandler implements CommandHandlerInterface {
  /**
   * @param iterable<BatchImageOperationInterface> $operations
   */
  public function __construct(
    private ImageStoreRepositoryInterface $imageRepository,
    #[AutowireIterator('batch_image.operation')]
    private iterable $operations,
  ) {}

  /**
   * @return array{processed: array<string>, failed: array<array{id: string, reason: string}>}
   */
  public function __invoke(
    BatchImagesCommand $command,
    string $userId,
  ): array {
    $userID = ID::fromString($userId);
    $processed = [];
    $failed = [];

    $activeOperations = array_filter(
      iterator_to_array($this->operations),
      static fn (BatchImageOperationInterface $op) => $op->supports($command),
    );

    foreach ($command->imageIds() as $imageId) {
      try {
        Conflict::retry(function () use ($imageId, $userID, $command, $activeOperations): void {
          $image = $this->imageRepository->get(ID::fromString($imageId));

          if (!$image->isOwnedBy($userID)) {
            throw new ForbiddenException();
          }

          foreach ($activeOperations as $operation) {
            $operation->apply($image, $command, $userID);
          }

          $this->imageRepository->store($image);
        });

        $processed[] = $imageId;
      } catch (\Throwable $e) {
        $failed[] = ['id' => $imageId, 'reason' => $e->getMessage()];
      }
    }

    return [
      'processed' => $processed,
      'failed' => $failed,
    ];
  }
}
