<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Shared\Domain\ValueObject\ID;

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
  public function load(ID $id): HasResource {
    throw new \LogicException('The video double loads no object.');
  }

  #[\Override]
  public function resolve(array $ids): array {
    return [];
  }
}
