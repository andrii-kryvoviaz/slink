<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Resource\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\Collection;
use Slink\Collection\Domain\ValueObject\CollectionDescription;
use Slink\Collection\Domain\ValueObject\CollectionName;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Tests\Support\ResourceSeams;

#[Group('sc-1216')]
final class ResourceTest extends TestCase {
  use ResourceSeams;

  #[Test]
  public function anImageIsMediaHoldingAResourceItDoesNotExtend(): void {
    $image = $this->image(ID::generate());

    self::assertInstanceOf(self::declared('Slink\\Media\\Domain\\Media'), $image);
    self::assertInstanceOf(self::domain('HasResource'), $image);
    self::assertInstanceOf(self::domain('Resource'), self::resourceOf($image));
    self::assertFalse(\is_subclass_of(self::declared(Media::class), self::domain('Resource')));
  }

  #[Test]
  public function aCollectionHoldsAResourceItDoesNotExtendAndIsNotMedia(): void {
    $collection = $this->collection(ID::generate());

    self::assertInstanceOf(self::domain('HasResource'), $collection);
    self::assertInstanceOf(self::domain('Resource'), self::resourceOf($collection));
    self::assertFalse(\is_subclass_of(self::declared(Collection::class), self::domain('Resource')));
    self::assertFalse(\is_subclass_of(self::declared(Collection::class), self::declared('Slink\\Media\\Domain\\Media')));
  }

  #[Test]
  #[TestWith(['Commentable'])]
  #[TestWith(['Bookmarkable'])]
  #[TestWith(['Taggable'])]
  #[TestWith(['Shareable'])]
  public function allMediaHasTheCapability(string $capability): void {
    self::assertTrue(\is_a(self::declared('Slink\\Media\\Domain\\Media'), self::domain($capability), true));
  }

  #[Test]
  public function theResourceOfANewImageIsOwnedByItsUploaderOnly(): void {
    $ownerId = ID::generate();

    $this->assertOwnedOnlyBy($ownerId, $this->image($ownerId));
  }

  #[Test]
  public function theResourceOfANewCollectionIsOwnedByItsCreatorOnly(): void {
    $ownerId = ID::generate();

    $this->assertOwnedOnlyBy($ownerId, $this->collection($ownerId));
  }

  #[Test]
  public function theResourceOfAGuestImageHasNoOwner(): void {
    $resource = self::resourceOf($this->image(null));

    self::assertFalse($resource->isOwnedBy(ID::generate()));
  }

  #[Test]
  public function aReloadedImageAndItsViewAreOwnedAsTheResourceRowSays(): void {
    $ownerId = ID::generate();
    $uuid = ID::generate()->toString();
    $view = new MediaView(
      $uuid,
      $this->resourceRow($uuid, ResourceType::Image, $ownerId),
      MediaAttributes::create('stored.png', 'Stored', true),
      new MediaMetadata(1024, 'image/png', new Image(2, 2)),
    );

    $this->assertOwnedOnlyBy($ownerId, $view);
    $this->assertOwnedOnlyBy($ownerId, Media::fromView($view, []));
  }

  #[Test]
  public function aReloadedCollectionAndItsViewAreOwnedAsTheResourceRowSays(): void {
    $ownerId = ID::generate();
    $uuid = ID::generate()->toString();
    $view = new CollectionView(
      $uuid,
      $this->resourceRow($uuid, ResourceType::Collection, $ownerId),
      'Stored name',
      'Stored description',
    );

    $this->assertOwnedOnlyBy($ownerId, $view);
    $this->assertOwnedOnlyBy($ownerId, Collection::fromView($view));
  }

  private function assertOwnedOnlyBy(ID $ownerId, object $holder): void {
    $resource = self::resourceOf($holder);

    self::assertTrue($resource->isOwnedBy($ownerId));
    self::assertFalse($resource->isOwnedBy(ID::generate()));
    self::assertFalse($resource->isOwnedBy(null));
  }

  private function resourceRow(string $uuid, ResourceType $type, ID $ownerId): ResourceView {
    $owner = $this->createStub(UserView::class);
    $owner->method('getUuid')->willReturn($ownerId->toString());

    return new ResourceView($uuid, $type, $owner, 0, DateTime::fromString('2021-02-03 04:05:06'));
  }

  private function image(?ID $ownerId): Media {
    return Media::create(
      ID::generate(),
      $ownerId,
      MediaAttributes::create('new.png', 'New', true),
      new MediaMetadata(1024, 'image/png', new Image(2, 2)),
    );
  }

  private function collection(ID $ownerId): Collection {
    return Collection::create(
      ID::generate(),
      $ownerId,
      CollectionName::fromString('New collection'),
      CollectionDescription::fromString(''),
    );
  }
}
