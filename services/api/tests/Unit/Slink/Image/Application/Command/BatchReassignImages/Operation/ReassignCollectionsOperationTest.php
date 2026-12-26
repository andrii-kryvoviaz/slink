<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Command\BatchReassignImages\Operation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Feed\Application\Command\AddItems\AddItemsHandler;
use Slink\Feed\Application\Command\RemoveItems\RemoveItemsHandler;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Image\Application\Command\BatchReassignImages\BatchReassignImagesCommand;
use Slink\Image\Application\Command\BatchReassignImages\Operation\ReassignCollectionsOperation;
use Slink\Image\Domain\Image;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ReassignCollectionsOperationTest extends TestCase {
  private const USER_ID = '123e4567-e89b-12d3-a456-426614174000';
  private const IMAGE_ID = '11111111-1111-1111-1111-111111111111';
  private const COLLECTION_ID_1 = '55555555-5555-5555-5555-555555555555';
  private const COLLECTION_ID_2 = '66666666-6666-6666-6666-666666666666';

  /**
   * @throws Exception
   */
  #[Test]
  public function itSupportsCommandWithCollectionIds(): void {
    $command = new BatchReassignImagesCommand([
      self::IMAGE_ID => ['collectionIds' => [self::COLLECTION_ID_1]],
    ]);

    $operation = $this->operation($this->createStub(ItemRepositoryInterface::class));

    $this->assertTrue($operation->supports($command, self::IMAGE_ID));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itDoesNotSupportCommandWithoutCollectionIds(): void {
    $command = new BatchReassignImagesCommand([
      self::IMAGE_ID => ['tagIds' => ['33333333-3333-3333-3333-333333333333']],
    ]);

    $operation = $this->operation($this->createStub(ItemRepositoryInterface::class));

    $this->assertFalse($operation->supports($command, self::IMAGE_ID));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itAddsToAndRemovesFromCollections(): void {
    $command = new BatchReassignImagesCommand([
      self::IMAGE_ID => ['collectionIds' => [self::COLLECTION_ID_2]],
    ]);
    $held = $this->heldItem();
    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->method('getCollectionIdsByImageIds')->willReturn([self::IMAGE_ID => [self::COLLECTION_ID_1]]);
    $items->method('findByResources')->willReturnMap([
      [self::COLLECTION_ID_1, [self::IMAGE_ID], [self::IMAGE_ID => $held]],
      [self::COLLECTION_ID_2, [self::IMAGE_ID], []],
    ]);
    $items->expects($this->once())->method('add')->with($this->callback(
      static fn (Item $item): bool => $item->getRoot()->getUuid() === self::COLLECTION_ID_2
        && $item->getResourceId() === self::IMAGE_ID,
    ));
    $items->expects($this->once())->method('remove')->with($held);

    $this->operation($items)->apply($this->createStub(Image::class), $command, self::IMAGE_ID, ID::fromString(self::USER_ID));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itKeepsGoingWhenTheFeedRefusesOneCollection(): void {
    $command = new BatchReassignImagesCommand([
      self::IMAGE_ID => ['collectionIds' => [self::COLLECTION_ID_1, self::COLLECTION_ID_2]],
    ]);
    $added = [];
    $items = $this->createStub(ItemRepositoryInterface::class);
    $items->method('getCollectionIdsByImageIds')->willReturn([]);
    $items->method('add')->willReturnCallback(static function (Item $item) use (&$added): void {
      $added[] = $item->getRoot()->getUuid();
    });

    $this->operation($items, self::COLLECTION_ID_1)
      ->apply($this->createStub(Image::class), $command, self::IMAGE_ID, ID::fromString(self::USER_ID));

    $this->assertSame([self::COLLECTION_ID_2], $added);
  }

  private function heldItem(): Item {
    return Item::ofResource(
      ID::generate()->toString(),
      Feed::collection(self::COLLECTION_ID_1),
      $this->resource(),
      null,
      1.0,
      DateTime::now(),
    );
  }

  private function resource(): ResourceView {
    return new ResourceView(self::IMAGE_ID, ResourceType::Image, null, 0, DateTime::now());
  }

  /**
   * @throws Exception
   */
  private function operation(ItemRepositoryInterface $items, ?string $refusedFeed = null): ReassignCollectionsOperation {
    $feeds = $this->createStub(FeedRepositoryInterface::class);
    $feeds->method('oneById')->willReturnCallback(static fn (string $id): Feed => Feed::collection($id));

    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturn($this->resource());

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturnCallback(
      static fn (mixed $attribute, mixed $subject): bool => !$subject instanceof FeedAccessContext
        || $subject->feed->getUuid() !== $refusedFeed,
    );

    return new ReassignCollectionsOperation(
      $items,
      new AddItemsHandler($feeds, $items, $resources, $access),
      new RemoveItemsHandler($feeds, $items, $resources, $access),
    );
  }
}
