<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Feed\Application\Service\Explore;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

trait ExploreSeams {
  private function explore(?ItemRepositoryInterface $items = null): Explore {
    $feeds = $this->createStub(FeedRepositoryInterface::class);
    $feeds->method('explore')->willReturn(Feed::explore(ID::generate()->toString()));

    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturnCallback(
      static fn (string $id): ResourceView => new ResourceView($id, ResourceType::Image, null, 0, DateTime::now()),
    );

    return new Explore(
      $feeds,
      $items ?? $this->createStub(ItemRepositoryInterface::class),
      $resources,
    );
  }
}
