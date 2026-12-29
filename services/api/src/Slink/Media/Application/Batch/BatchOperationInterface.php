<?php

declare(strict_types=1);

namespace Slink\Media\Application\Batch;

use Slink\Media\Domain\Media;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * @template T of BatchCommandInterface
 */
#[AutoconfigureTag]
interface BatchOperationInterface {
  public function access(): ResourceAccess;

  /**
   * @param array<string, Media> $media
   * @param T $command
   * @throws RefusedException
   */
  public function apply(array $media, BatchCommandInterface $command): void;
}
