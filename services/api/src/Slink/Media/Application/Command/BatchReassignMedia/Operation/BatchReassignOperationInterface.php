<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia\Operation;

use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Domain\Media;
use Slink\Shared\Domain\ValueObject\ID;

interface BatchReassignOperationInterface {
  public function supports(BatchReassignMediaCommand $command, string $mediaId): bool;
  public function apply(Media $media, BatchReassignMediaCommand $command, string $mediaId, ID $userId): void;
}
