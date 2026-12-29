<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchDeleteMedia;

use Slink\Media\Application\Batch\BatchCommandInterface;
use Slink\Media\Application\Batch\BatchOperationInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * @implements BatchOperationInterface<BatchDeleteMediaCommand>
 */
#[AsTaggedItem(index: BatchDeleteMediaCommand::class)]
final readonly class BatchDeleteMediaOperation implements BatchOperationInterface {
  public function access(): ResourceAccess {
    return ResourceAccess::Delete;
  }

  public function apply(array $media, BatchCommandInterface $command): void {
    foreach ($media as $item) {
      $item->delete($command->preserveOnDisk());
    }
  }
}
