<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Resource\Domain\Service\ResourceAdapterInterface;

final readonly class VideoResourceAdapter implements ResourceAdapterInterface {
  /**
   * @param class-string $resourceClass
   */
  public function __construct(private string $resourceClass) {}

  #[\Override]
  public function resourceClass(): string {
    return $this->resourceClass;
  }

  #[\Override]
  public function resolve(array $ids): array {
    return [];
  }
}
