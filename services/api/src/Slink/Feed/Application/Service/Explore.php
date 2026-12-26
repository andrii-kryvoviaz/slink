<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Service;

use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Position;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class Explore {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private ResourceRepositoryInterface $resources,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function add(ID $resourceId): void {
    $feed = $this->feeds->explore();

    if ($this->items->findByResource($feed->getUuid(), $resourceId->toString()) !== null) {
      return;
    }

    $resource = $this->resources->findById($resourceId->toString()) ?? throw new NotFoundException();
    $addedAt = DateTime::now();

    $this->items->add(Item::ofResource(
      ID::ordered()->toString(),
      $feed,
      $resource,
      $resource->getUser(),
      Position::at($addedAt),
      $addedAt,
    ));
  }

  public function remove(ID $resourceId): void {
    $item = $this->items->findByResource($this->feeds->explore()->getUuid(), $resourceId->toString());

    if ($item !== null) {
      $this->items->remove($item);
    }
  }
}
