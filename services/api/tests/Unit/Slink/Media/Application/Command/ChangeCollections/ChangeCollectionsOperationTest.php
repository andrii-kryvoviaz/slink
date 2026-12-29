<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\ChangeCollections;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Media\Application\Batch\RefusedException;
use Slink\Media\Application\Command\ChangeCollections\ChangeCollectionsCommand;
use Slink\Media\Application\Command\ChangeCollections\ChangeCollectionsOperation;
use Slink\Media\Domain\Media;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ChangeCollectionsOperationTest extends TestCase {
  private const IMAGE_ID = '11111111-1111-1111-1111-111111111111';
  private const HELD_ID = '55555555-5555-5555-5555-555555555555';
  private const OTHER_ID = '66666666-6666-6666-6666-666666666666';
  private const FOREIGN_ID = '77777777-7777-7777-7777-777777777777';

  /** @var list<string> */
  private array $removed = [];

  /** @var list<string> */
  private array $added = [];

  /**
   * @throws Exception
   */
  #[Test]
  public function itAddsToAndRemovesFromCollections(): void {
    $this->apply(new ChangeCollectionsCommand([self::IMAGE_ID], add: [self::OTHER_ID], remove: [self::HELD_ID]));

    self::assertSame([self::HELD_ID], $this->removed);
    self::assertSame([self::OTHER_ID], $this->added);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itLeavesACollectionInNeitherListAlone(): void {
    $this->apply(new ChangeCollectionsCommand([self::IMAGE_ID], add: [self::OTHER_ID]));

    self::assertSame([], $this->removed);
    self::assertSame([self::OTHER_ID], $this->added);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itKeepsTheItemOfACollectionToRemoveAndToAdd(): void {
    $this->apply(new ChangeCollectionsCommand([self::IMAGE_ID], add: [self::HELD_ID], remove: [self::HELD_ID]));

    self::assertSame([], $this->removed);
    self::assertSame([], $this->added);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itIgnoresACollectionToRemoveFromThatTheFeedRefuses(): void {
    $this->apply(new ChangeCollectionsCommand([self::IMAGE_ID], remove: [self::FOREIGN_ID, self::HELD_ID]));

    self::assertSame([self::HELD_ID], $this->removed);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itRefusesTheWholeRequestOverACollectionToAddToThatTheFeedRefuses(): void {
    try {
      $this->apply(new ChangeCollectionsCommand([self::IMAGE_ID], add: [self::OTHER_ID, self::FOREIGN_ID], remove: [self::HELD_ID]));
      self::fail('The request was not refused.');
    } catch (RefusedException $refusal) {
      self::assertInstanceOf(NotFoundException::class, $refusal->cause);
    }

    self::assertSame([], [...$this->removed, ...$this->added]);
  }

  /**
   * @throws Exception
   */
  private function apply(ChangeCollectionsCommand $command): void {
    $image = new ResourceView(self::IMAGE_ID, ResourceType::Image, null, 0, DateTime::now());
    $foreign = Item::in(Feed::collection(self::FOREIGN_ID), $image);
    $held = Item::in(Feed::collection(self::HELD_ID), $image);

    $items = $this->createStub(ItemRepositoryInterface::class);
    $items->method('findInCollections')->willReturn([self::IMAGE_ID => [self::HELD_ID => $held, self::FOREIGN_ID => $foreign]]);
    $items->method('replace')->willReturnCallback(function (array $removed, array $added): void {
      $this->removed = self::roots(...$removed);
      $this->added = self::roots(...$added);
    });

    $feeds = $this->createStub(FeedRepositoryInterface::class);
    $feeds->method('collections')->willReturnCallback(
      static fn (array $ids): array => array_combine($ids, array_map(Feed::collection(...), $ids)),
    );

    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturn($image);

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturnCallback(
      static fn (mixed $attribute, mixed $subject): bool => $subject instanceof FeedAccessContext
        && $subject->feed->getUuid() !== self::FOREIGN_ID,
    );

    new ChangeCollectionsOperation($resources, $feeds, $items, $access)
      ->apply([self::IMAGE_ID => $this->createStub(Media::class)], $command);
  }

  /**
   * @return list<string>
   */
  private static function roots(Item ...$items): array {
    return array_values(array_map(static fn (Item $item): string => $item->getRoot()->getUuid(), $items));
  }
}
