<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Infrastructure\EventListener;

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
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Infrastructure\EventListener\ImageFeedChangeListener;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Image\Infrastructure\Message\ImageFeedChanged;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-886')]
#[Group('sc-1711')]
final class ImageFeedChangeListenerTest extends TestCase {
  use AccessSeams;
  use VisibilitySeams;

  private const UUID = 'image-uuid-1';

  private function imageView(bool $isPublic): ImageView {
    $image = $this->createStub(ImageView::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));
    $image->method('getAttributes')->willReturn(ImageAttributes::create('photo.png', 'a photo', !$isPublic));
    $image->method('getUuid')->willReturn(self::UUID);

    return $image;
  }

  private function listener(MessageBusInterface $bus, bool $isPublic): ImageFeedChangeListener {
    return self::assembled(ImageFeedChangeListener::class, $bus, $this->visibilityAnswering($isPublic));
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
      ->with($this->callback(static function (ImageFeedChanged $message) use ($eventType): bool {
        self::assertSame(self::UUID, $message->imageId);
        self::assertSame($eventType, $message->eventType->value);
        self::assertSame(['imageId', 'eventType'], array_keys(get_object_vars($message)));

        return true;
      }))
      ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

    return $bus;
  }

  /**
   * @param array<string, array{0: mixed, 1: mixed}> $changeSet
   */
  private function updateArgs(ImageView $image, array $changeSet): PostUpdateEventArgs {
    $unitOfWork = $this->createStub(UnitOfWork::class);
    $unitOfWork->method('getEntityChangeSet')->willReturn($changeSet);

    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

    return new PostUpdateEventArgs($image, $entityManager);
  }

  #[Test]
  public function itQueuesImageAddedWhenPublicImageIsPersisted(): void {
    $image = $this->imageView(true);
    $messageBus = $this->busExpecting('image_added');

    $listener = $this->listener($messageBus, true);
    $listener->postPersist($image, new PostPersistEventArgs($image, $this->createStub(EntityManagerInterface::class)));
  }

  #[Test]
  public function itQueuesNothingWhenNonPublicImageIsPersisted(): void {
    $image = $this->imageView(false);

    $listener = $this->listener($this->busExpectingNothing(), false);
    $listener->postPersist($image, new PostPersistEventArgs($image, $this->createStub(EntityManagerInterface::class)));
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
    $messageBus = $this->busExpecting('image_updated');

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

  private function bookmarkOn(ImageView $image): BookmarkView {
    $bookmark = $this->createStub(BookmarkView::class);
    $bookmark->method('getResourceId')->willReturn($image->getUuid());

    return $bookmark;
  }

  #[Test]
  public function itQueuesImageUpdatedWhenABookmarkIsAddedToAPublicImage(): void {
    $bookmark = $this->bookmarkOn($this->imageView(true));
    $messageBus = $this->busExpecting('image_updated');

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
    $messageBus = $this->busExpecting('image_updated');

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
