<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Feed\Infrastructure\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Position;
use Slink\Feed\Infrastructure\EventListener\ResourceFeedChangeListener;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Feed\Infrastructure\Message\ResourceFeedChanged;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-886')]
#[Group('sc-1711')]
final class ResourceFeedChangeListenerTest extends TestCase {
  use AccessSeams;
  use VisibilitySeams;

  private const UUID = 'image-uuid-1';

  private function imageView(bool $isPublic): MediaView {
    $image = $this->createStub(MediaView::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));
    $image->method('getResource')->willReturn(new ResourceView(self::UUID, ResourceType::Image, null, 0, DateTime::now()));
    $image->method('getAttributes')->willReturn(MediaAttributes::create('photo.png', 'a photo'));
    $image->method('getUuid')->willReturn(self::UUID);

    return $image;
  }

  private function listener(MessageBusInterface $bus, bool $isPublic): ResourceFeedChangeListener {
    return self::assembled(ResourceFeedChangeListener::class, $bus, $this->visibilityAnswering($isPublic), $this->createStub(ItemRepositoryInterface::class));
  }

  private function busExpectingNothing(): MockObject&MessageBusInterface {
    $bus = $this->createMock(MessageBusInterface::class);
    $bus->expects($this->never())->method('dispatch');

    return $bus;
  }

  private function busExpecting(string $eventType): MockObject&MessageBusInterface {
    $bus = $this->createMock(MessageBusInterface::class);
    $bus->expects($this->once())
      ->method('dispatch')
      ->with($this->callback(static function (ResourceFeedChanged $message) use ($eventType): bool {
        self::assertSame(self::UUID, $message->resourceId);
        self::assertSame(ResourceType::Image, $message->resourceType);
        self::assertSame($eventType, $message->eventType->value);
        self::assertSame(['resourceId', 'resourceType', 'eventType'], array_keys(get_object_vars($message)));

        return true;
      }))
      ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

    return $bus;
  }

  /**
   * @param array<string, array{0: mixed, 1: mixed}> $changeSet
   */
  private function updateArgs(MediaView $image, array $changeSet): PostUpdateEventArgs {
    $unitOfWork = $this->createStub(UnitOfWork::class);
    $unitOfWork->method('getEntityChangeSet')->willReturn($changeSet);

    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

    return new PostUpdateEventArgs($image, $entityManager);
  }

  private function item(Feed $feed): Item {
    $resource = new ResourceView(self::UUID, ResourceType::Image, null, 0, DateTime::now());

    return Item::ofResource('item-uuid-1', $feed, $resource, null, Position::of(1.0), DateTime::now());
  }

  #[Test]
  #[Group('sc-1716')]
  public function itQueuesImageAddedWhenAnExploreItemIsPersisted(): void {
    $item = $this->item(Feed::explore('feed-uuid-1'));

    $listener = $this->listener($this->busExpecting('resource_added'), true);
    $listener->postPersistItem($item, new PostPersistEventArgs($item, $this->createStub(EntityManagerInterface::class)));
  }

  #[Test]
  #[Group('sc-1716')]
  public function itQueuesNothingWhenACollectionItemIsPersisted(): void {
    $item = $this->item(Feed::collection('feed-uuid-1'));

    $listener = $this->listener($this->busExpectingNothing(), true);
    $listener->postPersistItem($item, new PostPersistEventArgs($item, $this->createStub(EntityManagerInterface::class)));
  }

  /**
   * @return array<string, array{0: string}>
   */
  public static function relevantChangeProvider(): array {
    return [
      'description' => ['attributes.description'],
      'alt' => ['attributes.alt'],
      'file name' => ['attributes.fileName'],
    ];
  }

  #[Test]
  #[DataProvider('relevantChangeProvider')]
  public function itQueuesImageUpdatedForRelevantChangeOnPublicImage(string $field): void {
    $image = $this->imageView(true);
    $messageBus = $this->busExpecting('resource_updated');

    $listener = $this->listener($messageBus, true);
    $listener->postUpdate($image, $this->updateArgs($image, [$field => ['old', 'new']]));
  }

  #[Test]
  public function itQueuesNothingForIrrelevantChangeOnPublicImage(): void {
    $image = $this->imageView(true);

    $listener = $this->listener($this->busExpectingNothing(), true);
    $listener->postUpdate($image, $this->updateArgs($image, ['attributes.views' => [1, 2]]));
  }

  #[Test]
  #[DataProvider('relevantChangeProvider')]
  public function itQueuesNothingForRelevantChangeOnNonPublicImage(string $field): void {
    $image = $this->imageView(false);

    $listener = $this->listener($this->busExpectingNothing(), false);
    $listener->postUpdate($image, $this->updateArgs($image, [$field => ['old', 'new']]));
  }

  private function bookmarkOn(MediaView $image): BookmarkView {
    $bookmark = $this->createStub(BookmarkView::class);
    $bookmark->method('getResourceId')->willReturn($image->getUuid());
    $bookmark->method('getResource')->willReturn(new ResourceView($image->getUuid(), ResourceType::Image, null, 0, DateTime::now()));

    return $bookmark;
  }

  #[Test]
  public function itQueuesImageUpdatedWhenABookmarkIsAddedToAPublicImage(): void {
    $bookmark = $this->bookmarkOn($this->imageView(true));
    $messageBus = $this->busExpecting('resource_updated');

    $listener = $this->listener($messageBus, true);
    $listener->postPersistBookmark($bookmark, new PostPersistEventArgs($bookmark, $this->createStub(EntityManagerInterface::class)));
  }

  #[Test]
  public function itQueuesNothingWhenABookmarkIsAddedToANonPublicImage(): void {
    $bookmark = $this->bookmarkOn($this->imageView(false));

    $listener = $this->listener($this->busExpectingNothing(), false);
    $listener->postPersistBookmark($bookmark, new PostPersistEventArgs($bookmark, $this->createStub(EntityManagerInterface::class)));
  }

  #[Test]
  public function itQueuesImageUpdatedWhenABookmarkIsRemovedFromAPublicImage(): void {
    $bookmark = $this->bookmarkOn($this->imageView(true));
    $messageBus = $this->busExpecting('resource_updated');

    $listener = $this->listener($messageBus, true);
    $listener->postRemoveBookmark($bookmark, new PostRemoveEventArgs($bookmark, $this->createStub(EntityManagerInterface::class)));
  }

  #[Test]
  public function itQueuesNothingWhenABookmarkIsRemovedFromANonPublicImage(): void {
    $bookmark = $this->bookmarkOn($this->imageView(false));

    $listener = $this->listener($this->busExpectingNothing(), false);
    $listener->postRemoveBookmark($bookmark, new PostRemoveEventArgs($bookmark, $this->createStub(EntityManagerInterface::class)));
  }
}
