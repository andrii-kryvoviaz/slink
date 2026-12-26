<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia\Operation;

use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Domain\Media;
use Slink\Shared\Domain\ValueObject\ID;

interface BatchReassignOperationInterface {
  /**
   * @param array<string, Media> $media
   */
  public function apply(BatchReassignMediaCommand $command, array $media, ID $userId): void;
}
