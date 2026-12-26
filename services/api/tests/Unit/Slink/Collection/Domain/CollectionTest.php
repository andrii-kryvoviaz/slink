<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\Collection;
use Slink\Collection\Domain\Event\CollectionWasCreated;
use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Collection\Domain\Event\CollectionWasUpdated;
use Slink\Collection\Domain\ValueObject\CollectionDescription;
use Slink\Collection\Domain\ValueObject\CollectionName;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;

#[Group('sc-1215')]
final class CollectionTest extends TestCase {
  #[Test]
  public function itCreatesCollection(): void {
    $id = ID::generate();
    $userId = ID::generate();
    $name = CollectionName::fromString('My Collection');
    $description = CollectionDescription::fromString('Test description');

    $collection = Collection::create($id, $userId, $name, $description);

    $events = $collection->releaseEvents();
    $this->assertCount(1, $events);
    $this->assertInstanceOf(CollectionWasCreated::class, $events[0]);
    
    $event = $events[0];
    $this->assertTrue($event->id->equals($id));
    $this->assertTrue($event->userId->equals($userId));
    $this->assertEquals($name->toString(), $event->name->toString());
    $this->assertEquals($description->toString(), $event->description->toString());

    $this->assertTrue($collection->getUserId()->equals($userId));
    $this->assertEquals($name->toString(), $collection->getName()->toString());
    $this->assertEquals($description->toString(), $collection->getDescription()->toString());
  }

  #[Test]
  public function itUpdatesCollection(): void {
    $collection = $this->createCollection();
    
    $newName = CollectionName::fromString('Updated Name');
    $newDescription = CollectionDescription::fromString('Updated description');
    
    $collection->update($newName, $newDescription);
    
    $events = $collection->releaseEvents();
    $this->assertCount(2, $events);
    $this->assertInstanceOf(CollectionWasUpdated::class, $events[1]);
    
    $event = $events[1];
    $this->assertEquals($newName->toString(), $event->name->toString());
    $this->assertEquals($newDescription->toString(), $event->description->toString());
  }

  #[Test]
  public function itDeletesCollection(): void {
    $collection = $this->createCollection();
    
    $collection->delete();
    
    $events = $collection->releaseEvents();
    $this->assertCount(2, $events);
    $this->assertInstanceOf(CollectionWasDeleted::class, $events[1]);
  }

  #[Test]
  public function itChecksOwnership(): void {
    $userId = ID::generate();
    $collection = Collection::create(
      ID::generate(),
      $userId,
      CollectionName::fromString('Test'),
      CollectionDescription::fromString('Test')
    );
    
    $collection->releaseEvents();
    
    $this->assertTrue($collection->isOwnedBy($userId));
    $this->assertFalse($collection->isOwnedBy(ID::generate()));
  }

  #[Test]
  public function itTracksUpdatedAt(): void {
    $collection = $this->createCollection();
    
    $this->assertNull($collection->getUpdatedAt());
    
    $collection->update(
      CollectionName::fromString('Updated'),
      CollectionDescription::fromString('Updated')
    );
    $collection->releaseEvents();
    
    $this->assertNotNull($collection->getUpdatedAt());
  }

  #[Test]
  #[Group('sc-1178')]
  public function itHydratesEveryFieldFromItsViews(): void {
    $id = ID::generate();
    $ownerId = ID::generate();
    $createdAt = DateTime::fromString('2021-02-03 04:05:06');
    $updatedAt = DateTime::fromString('2022-03-04 05:06:07');
    $view = $this->collectionView($id, $ownerId, 'Stored name', 'Stored description', $createdAt, $updatedAt);

    $collection = Collection::fromView($view);

    $this->assertTrue($id->equals($collection->aggregateRootId()));
    $this->assertSame($ownerId->toString(), $collection->getUserId()->toString());
    $this->assertSame('Stored name', $collection->getName()->toString());
    $this->assertSame('Stored description', $collection->getDescription()->toString());
    $this->assertTrue($createdAt->equals($collection->getCreatedAt()));
    $this->assertTrue($updatedAt->equals($collection->getUpdatedAt()));
  }

  #[Test]
  #[Group('sc-1178')]
  public function itHydratesACollectionWithoutDescriptionOrUpdates(): void {
    $view = $this->collectionView(description: '');

    $collection = Collection::fromView($view);

    $this->assertSame('', $collection->getDescription()->toString());
    $this->assertNull($collection->getUpdatedAt());
  }

  #[Test]
  #[Group('sc-1178')]
  public function itRecordsNoEventsWhenHydrated(): void {
    $view = $this->collectionView();

    $collection = Collection::fromView($view);

    $this->assertSame([], $collection->releaseEvents());
  }

  #[Test]
  #[Group('sc-1178')]
  public function itDeletesAHydratedCollection(): void {
    $id = ID::generate();
    $collection = Collection::fromView($this->collectionView($id));

    $collection->delete();

    $events = $collection->releaseEvents();
    $this->assertCount(1, $events);
    $this->assertInstanceOf(CollectionWasDeleted::class, $events[0]);
    $this->assertSame($id->toString(), $events[0]->id->toString());
  }

  #[Test]
  #[Group('sc-1178')]
  public function itChecksOwnershipOfAHydratedCollection(): void {
    $ownerId = ID::generate();
    $collection = Collection::fromView($this->collectionView(ownerId: $ownerId));

    $this->assertTrue($collection->isOwnedBy($ownerId));
    $this->assertFalse($collection->isOwnedBy(ID::generate()));
  }

  private function collectionView(
    ?ID $id = null,
    ?ID $ownerId = null,
    string $name = 'Stored name',
    string $description = 'Stored description',
    ?DateTime $createdAt = null,
    ?DateTime $updatedAt = null,
  ): CollectionView {
    $owner = $this->createStub(UserView::class);
    $owner->method('getUuid')->willReturn(($ownerId ?? ID::generate())->toString());

    $uuid = ($id ?? ID::generate())->toString();
    $resource = new ResourceView(
      $uuid,
      ResourceType::Collection,
      $owner,
      0,
      $createdAt ?? DateTime::fromString('2021-02-03 04:05:06'),
    );

    return new CollectionView($uuid, $resource, $name, $description, $updatedAt);
  }

  private function createCollection(): Collection {
    return Collection::create(
      ID::generate(),
      ID::generate(),
      CollectionName::fromString('Test Collection'),
      CollectionDescription::fromString('Test description')
    );
  }
}
