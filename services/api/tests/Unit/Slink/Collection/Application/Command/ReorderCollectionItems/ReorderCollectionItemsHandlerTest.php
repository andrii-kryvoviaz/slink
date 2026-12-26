<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Application\Command\ReorderCollectionItems;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Application\Command\ReorderCollectionItems\ReorderCollectionItemsCommand;
use Slink\Collection\Application\Command\ReorderCollectionItems\ReorderCollectionItemsHandler;
use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ReorderCollectionItemsHandlerTest extends TestCase {
  #[Test]
  public function itPlacesTheListedItemsInTheGivenOrder(): void {
    $collectionId = '0195a7c1-0000-7000-8000-000000000001';
    $first = $this->createMock(Item::class);
    $first->method('getResourceId')->willReturn('item-1');
    $second = $this->createMock(Item::class);
    $second->method('getResourceId')->willReturn('item-2');
    $third = $this->createMock(Item::class);
    $third->method('getResourceId')->willReturn('item-3');
    $third->expects(self::once())->method('moveTo')->with(1.0);
    $first->expects(self::once())->method('moveTo')->with(2.0);
    $second->expects(self::once())->method('moveTo')->with(3.0);

    $items = $this->createStub(ItemRepositoryInterface::class);
    $items->method('findByResources')->willReturn(['item-1' => $first, 'item-2' => $second, 'item-3' => $third]);

    $collection = $this->createMock(CollectionView::class);
    $collection->expects(self::once())->method('touch');
    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $collections->method('oneById')->willReturn($collection);

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    $handler = new ReorderCollectionItemsHandler(
      $collections,
      $this->feeds($collectionId),
      $items,
      $access,
    );

    $handler(new ReorderCollectionItemsCommand($collectionId, ['item-3', 'item-1', 'item-2']), 'user-id');
  }

  #[Test]
  public function itThrowsExceptionWhenUserDoesNotOwnCollection(): void {
    $this->expectException(CollectionAccessDeniedException::class);

    $collectionId = '0195a7c1-0000-7000-8000-000000000001';
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(false);

    $handler = new ReorderCollectionItemsHandler(
      $this->createStub(CollectionRepositoryInterface::class),
      $this->feeds($collectionId),
      $this->createStub(ItemRepositoryInterface::class),
      $access,
    );

    $handler(new ReorderCollectionItemsCommand($collectionId, []), 'other-user-id');
  }

  private function feeds(string $collectionId): FeedRepositoryInterface {
    $feeds = $this->createStub(FeedRepositoryInterface::class);
    $feeds->method('oneById')->willReturn(Feed::collection($collectionId));

    return $feeds;
  }
}
