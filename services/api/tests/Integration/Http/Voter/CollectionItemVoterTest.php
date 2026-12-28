<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Collection\Infrastructure\Security\Voter\CollectionItemVoter;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\HasResource;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('sc-1217')]
final class CollectionItemVoterTest extends AccessTestCase {
  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function anImageInASharedCollectionIsViewedAndNothingMore(string $actor): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->sharedCollectionWith($imageId);
    $resource = $this->imageResource($imageId);

    self::assertSame([ResourceAccess::View], $this->grantedBy(CollectionItemVoter::class, $actor, $resource));
    self::assertTrue($this->viewsItem($actor, self::context($resource, collectionId: $collectionId)));
  }

  #[Test]
  #[Group('sc-1723')]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aPrivateImageInAPublishedCollectionIsViewedAndNothingMore(string $actor): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->collectionWith($imageId);
    $this->addToExplore($this->ownerToken, $collectionId);
    $resource = $this->imageResource($imageId);

    self::assertSame([ResourceAccess::View], $this->grantedBy(CollectionItemVoter::class, $actor, $resource));
    self::assertTrue($this->viewsItem($actor, self::context($resource, collectionId: $collectionId)));

    $this->removeFromExplore($this->ownerToken, $collectionId);
    $resource = $this->imageResource($imageId);

    self::assertFalse($this->viewsItem($actor, $resource));
    self::assertFalse($this->viewsItem($actor, self::context($resource, collectionId: $collectionId)));
  }

  #[Test]
  #[Group('sc-1723')]
  public function anImageInAPublishedCollectionStaysClosedUnlessItsOwnerAddedIt(): void {
    $this->bootActors();
    $foreign = $this->uploadImage($this->ownerToken, false);
    $unowned = $this->uploadImage($this->nonOwnerToken, false);
    $added = $this->uploadImage($this->nonOwnerToken, false);
    $collectionId = $this->createCollection($this->nonOwnerToken);
    $this->seedCollectionItem($collectionId, $foreign);
    $this->seedCollectionItem($collectionId, $unowned);
    $this->seedCollectionItem($collectionId, $added);
    $this->removeOwner($unowned);
    $this->addToExplore($this->nonOwnerToken, $collectionId);

    self::assertTrue($this->viewsItem('guest', self::context($this->imageResource($added), collectionId: $collectionId)));

    foreach ([$foreign, $unowned] as $imageId) {
      $resource = $this->imageResource($imageId);

      foreach (['nonOwner', 'guest'] as $actor) {
        self::assertFalse($this->viewsItem($actor, $resource));
        self::assertFalse($this->viewsItem($actor, self::context($resource, collectionId: $collectionId)));
      }
    }
  }

  #[Test]
  public function anImageInNoSharedCollectionStaysClosed(): void {
    $this->bootActors();
    $loose = $this->uploadImage($this->ownerToken, false);
    $private = $this->uploadImage($this->ownerToken, false);
    $unpublished = $this->uploadImage($this->ownerToken, false);
    $this->collectionWith($private);
    $this->unpublishShare(
      $this->ownerToken,
      $this->createCollectionShare($this->ownerToken, $this->collectionWith($unpublished)),
    );

    foreach ([$loose, $private, $unpublished] as $imageId) {
      self::assertFalse($this->viewsItem('nonOwner', $this->imageResource($imageId)));
    }
  }

  #[Test]
  public function theCollectionNamedInTheUrlMustHoldTheImage(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->sharedCollectionWith($imageId);
    $elsewhere = $this->sharedCollectionWith($this->uploadImage($this->ownerToken, false));
    $closed = $this->collectionWith($imageId);
    $resource = $this->imageResource($imageId);

    self::assertFalse($this->viewsItem('nonOwner', self::context($resource, collectionId: $elsewhere)));
    self::assertFalse($this->viewsItem('nonOwner', self::context($resource, collectionId: $closed)));
  }

  #[Test]
  public function anImageAddedByAnotherUserThanItsOwnerStaysClosed(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->createCollection($this->nonOwnerToken);
    $this->seedCollectionItem($collectionId, $imageId);
    $this->publishShare($this->nonOwnerToken, $this->createCollectionShare($this->nonOwnerToken, $collectionId));
    $resource = $this->imageResource($imageId);

    foreach (['nonOwner', 'guest'] as $actor) {
      self::assertFalse($this->viewsItem($actor, $resource));
      self::assertFalse($this->viewsItem($actor, self::context($resource, collectionId: $collectionId)));
    }
  }

  #[Test]
  public function anImageWithoutAnOwnerStaysClosed(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->sharedCollectionWith($imageId);
    $this->removeOwner($imageId);
    $resource = $this->imageResource($imageId);

    self::assertFalse($this->viewsItem('nonOwner', $resource));
    self::assertFalse($this->viewsItem('nonOwner', self::context($resource, collectionId: $collectionId)));
  }

  #[Test]
  public function aCollectionIsNotAnItemOfAnother(): void {
    $this->bootActors();
    $resource = $this->collectionResource($this->sharedCollectionWith());

    self::assertFalse($this->viewsItem('nonOwner', $resource));
  }

  #[Test]
  public function theCollectionGuestGateHidesItemsBeforeAnyPasswordPrompt(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->lockedCollectionShare($this->collectionWith($imageId));
    $resource = $this->imageResource($imageId);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForCollectionShares' => true]);

    self::assertFalse($this->viewsItem('guest', $resource));
  }

  #[Test]
  public function onlyALockedCollectionAsksForItsPassword(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $shareId = $this->lockedCollectionShare($this->collectionWith($imageId));
    $resource = $this->imageResource($imageId);

    try {
      $this->viewsItem('nonOwner', $resource);
      self::fail('No password was asked for');
    } catch (SharePasswordRequiredException $exception) {
      self::assertSame($shareId, $exception->getShareId());
    }
  }

  #[Test]
  public function onlyAnExpiredCollectionReportsThatItExpired(): void {
    $clock = self::mockTime();
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $shareId = $this->publishedCollectionShare($this->collectionWith($imageId));
    $this->setShareExpiration($this->ownerToken, $shareId, $this->futureIso(1));
    $resource = $this->imageResource($imageId);
    $clock->sleep(2);

    $this->expectException(ShareExpiredException::class);

    $this->viewsItem('nonOwner', $resource);
  }

  /**
   * @param list<string> $states
   */
  #[Test]
  #[TestWith([['locked', 'open']])]
  #[TestWith([['open', 'locked']])]
  #[TestWith([['expired', 'open']])]
  #[TestWith([['open', 'expired']])]
  public function anOpenCollectionGrantsDespiteTheOthers(array $states): void {
    $clock = self::mockTime();
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->collectionsIn($imageId, $states);
    $resource = $this->imageResource($imageId);
    $clock->sleep(2);

    self::assertTrue($this->viewsItem('nonOwner', $resource));
  }

  /**
   * @param list<string> $states
   */
  #[Test]
  #[TestWith([['locked', 'expired']])]
  #[TestWith([['expired', 'locked']])]
  public function thePasswordIsAskedForBeforeExpiryIsReported(array $states): void {
    $clock = self::mockTime();
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->collectionsIn($imageId, $states);
    $resource = $this->imageResource($imageId);
    $clock->sleep(2);

    $this->expectException(SharePasswordRequiredException::class);

    $this->viewsItem('nonOwner', $resource);
  }

  #[Test]
  public function aLockedCollectionInTheUrlIsNotBypassedByAnOpenOne(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $locked = $this->collectionWith($imageId);
    $this->lockedCollectionShare($locked);
    $this->sharedCollectionWith($imageId);
    $context = self::context($this->imageResource($imageId), collectionId: $locked);

    $this->expectException(SharePasswordRequiredException::class);

    $this->viewsItem('nonOwner', $context);
  }

  #[Test]
  public function itAbstainsForAnUnknownAttributeOrSubject(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->sharedCollectionWith($imageId);
    $resource = $this->imageResource($imageId);

    self::assertSame(
      VoterInterface::ACCESS_ABSTAIN,
      $this->vote(CollectionItemVoter::class, 'nonOwner', 'unknown.attribute', $resource),
    );
    self::assertSame(
      VoterInterface::ACCESS_ABSTAIN,
      $this->vote(CollectionItemVoter::class, 'nonOwner', ResourceAccess::View, new \stdClass()),
    );
  }

  /**
   * @param list<string> $states
   */
  private function collectionsIn(string $imageId, array $states): void {
    foreach ($states as $state) {
      $shareId = $this->publishedCollectionShare($this->collectionWith($imageId));

      if ($state === 'locked') {
        $this->setSharePassword($this->ownerToken, $shareId, self::SHARE_PASSWORD);
      }

      if ($state === 'expired') {
        $this->setShareExpiration($this->ownerToken, $shareId, $this->futureIso(1));
      }
    }
  }

  private function viewsItem(string $actor, HasResource $subject): bool {
    return $this->vote(CollectionItemVoter::class, $actor, ResourceAccess::View, $subject) === VoterInterface::ACCESS_GRANTED;
  }
}
