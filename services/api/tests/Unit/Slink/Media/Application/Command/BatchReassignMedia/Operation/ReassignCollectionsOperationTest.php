<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\BatchReassignMedia\Operation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Feed\Application\Service\Membership;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Feed\Domain\ValueObject\Position;
use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Application\Command\BatchReassignMedia\Operation\ReassignCollectionsOperation;
use Slink\Media\Domain\Media;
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
  public function itLeavesTheCollectionsOfAnImageWithoutCollectionIdsAlone(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID => ['tagIds' => ['33333333-3333-3333-3333-333333333333']],
    ]);

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->never())->method('add');
    $items->expects($this->never())->method('remove');

    $this->operation($items, [self::IMAGE_ID => [self::COLLECTION_ID_1]])
      ->apply($command, [self::IMAGE_ID => $this->image()], ID::fromString(self::USER_ID));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itAddsToAndRemovesFromCollections(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID => ['collectionIds' => [self::COLLECTION_ID_2]],
    ]);
    $held = $this->heldItem();
    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->method('findByResources')->willReturnMap([
      [self::COLLECTION_ID_1, [self::IMAGE_ID], [self::IMAGE_ID => $held]],
      [self::COLLECTION_ID_2, [self::IMAGE_ID], []],
    ]);
    $items->expects($this->once())->method('add')->with($this->callback(
      static fn (Item $item): bool => $item->getRoot()->getUuid() === self::COLLECTION_ID_2
        && $item->getResourceId() === self::IMAGE_ID,
    ));
    $items->expects($this->once())->method('remove')->with($held);

    $this->operation($items, [self::IMAGE_ID => [self::COLLECTION_ID_1]])->apply($command, [self::IMAGE_ID => $this->image()], ID::fromString(self::USER_ID));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itKeepsGoingWhenTheFeedRefusesOneCollection(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID => ['collectionIds' => [self::COLLECTION_ID_1, self::COLLECTION_ID_2]],
    ]);
    $added = [];
    $items = $this->createStub(ItemRepositoryInterface::class);
    $items->method('add')->willReturnCallback(static function (Item $item) use (&$added): void {
      $added[] = $item->getRoot()->getUuid();
    });

    $this->operation($items, refusedFeed: self::COLLECTION_ID_1)
      ->apply($command, [self::IMAGE_ID => $this->image()], ID::fromString(self::USER_ID));

    $this->assertSame([self::COLLECTION_ID_2], $added);
  }

  /**
   * @throws Exception
   */
  private function image(): Media {
    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn($this->resource()->toResource());

    return $image;
  }

  private function heldItem(): Item {
    return Item::ofResource(
      ID::generate()->toString(),
      Feed::collection(self::COLLECTION_ID_1),
      $this->resource(),
      null,
      Position::of(1.0),
      DateTime::now(),
    );
  }

  private function resource(): ResourceView {
    return new ResourceView(self::IMAGE_ID, ResourceType::Image, null, 0, DateTime::now());
  }

  /**
   * @param array<string, list<string>> $memberships
   * @throws Exception
   */
  private function operation(ItemRepositoryInterface $items, array $memberships = [], ?string $refusedFeed = null): ReassignCollectionsOperation {
    $contents = $this->createStub(ContentRepositoryInterface::class);
    $contents->method('getCollectionIdsByImageIds')->willReturn($memberships);

    $feeds = $this->createStub(FeedRepositoryInterface::class);
    $feeds->method('collections')->willReturnCallback(static fn (array $ids): array => array_map(Feed::collection(...), $ids));

    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturn($this->resource());

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturnCallback(
      static fn (mixed $attribute, mixed $subject): bool => !$subject instanceof FeedAccessContext
        || $subject->feed->getUuid() !== $refusedFeed,
    );

    return new ReassignCollectionsOperation(
      $contents,
      $feeds,
      new Membership($items, $resources, $access),
      $access,
    );
  }
}
