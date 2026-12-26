<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Domain\ValueObject\Card;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class VideoResourceAdapter implements ResourceAdapterInterface {
  /**
   * @param class-string $resourceClass
   */
  public function __construct(
    private string $resourceClass,
    private ?Resource $resource = null,
  ) {}

  #[\Override]
  public function resourceClass(): string {
    return $this->resourceClass;
  }

  #[\Override]
  public function load(ID $id): HasResource {
    if ($this->resource === null) {
      throw new \LogicException('The video double holds no resource to load.');
    }

    return new Clip($this->resource);
  }

  #[\Override]
  public function resolve(array $ids): array {
    $cards = [];

    foreach ($ids as $id) {
      $cards[$id] = new Card('holiday clip', null, '/video/' . $id);
    }

    return $cards;
  }
}
