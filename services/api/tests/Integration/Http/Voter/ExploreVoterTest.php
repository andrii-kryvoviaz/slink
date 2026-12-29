<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\Security\Voter\ExploreVoter;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('sc-1217')]
final class ExploreVoterTest extends AccessTestCase {
  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function anImageOnExploreIsViewedAndNothingMore(string $actor): void {
    $this->bootActors();
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, true));

    self::assertSame([ResourceAccess::View, ResourceAccess::Detail], $this->grantedBy(ExploreVoter::class, $actor, $resource));
  }

  #[Test]
  public function aGuestIsRefusedExploreWhenUnauthenticatedAccessIsOff(): void {
    $this->bootActors();
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, true));
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);

    self::assertSame([], $this->grantedBy(ExploreVoter::class, 'guest', $resource));
    self::assertSame([ResourceAccess::View, ResourceAccess::Detail], $this->grantedBy(ExploreVoter::class, 'nonOwner', $resource));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function anImageThatIsNotOnExploreStaysClosed(string $actor): void {
    $this->bootActors();
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, false));

    self::assertSame([], $this->grantedBy(ExploreVoter::class, $actor, $resource));
  }

  #[Test]
  #[Group('sc-1723')]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aCollectionOnExploreIsViewedAndNothingMore(string $actor): void {
    $this->bootActors();
    $collectionId = $this->collectionWith();
    $this->addToExplore($this->ownerToken, $collectionId);

    self::assertSame([ResourceAccess::View, ResourceAccess::Detail], $this->grantedBy(ExploreVoter::class, $actor, $this->collectionResource($collectionId)));

    $this->removeFromExplore($this->ownerToken, $collectionId);
    self::assertSame([], $this->grantedBy(ExploreVoter::class, $actor, $this->collectionResource($collectionId)));
  }

  #[Test]
  #[Group('sc-1723')]
  public function aGuestIsRefusedACollectionOnExploreWhenUnauthenticatedAccessIsOff(): void {
    $this->bootActors();
    $collectionId = $this->collectionWith();
    $this->addToExplore($this->ownerToken, $collectionId);
    $resource = $this->collectionResource($collectionId);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);

    self::assertSame([], $this->grantedBy(ExploreVoter::class, 'guest', $resource));
    self::assertSame([ResourceAccess::View, ResourceAccess::Detail], $this->grantedBy(ExploreVoter::class, 'nonOwner', $resource));
  }

  #[Test]
  public function aCollectionAndATypeWithoutImagesAreNotOnExplore(): void {
    $this->bootActors();
    $collection = $this->collectionResource($this->collectionWith());

    self::assertSame([], $this->grantedBy(ExploreVoter::class, 'nonOwner', $collection));
    self::assertSame([], $this->grantedBy(ExploreVoter::class, 'nonOwner', self::resourceFor(ResourceType::Video, ID::generate())));
  }

  #[Test]
  public function itAbstainsOnAFileRequestSoTheRouteAsksForItsOwnReason(): void {
    $this->bootActors();
    $resource = $this->imageResource($imageId = $this->uploadImage($this->ownerToken, true));

    foreach ([
      self::context($resource, targetPath: \sprintf('/image/%s.png', $imageId)),
      self::context($resource, collectionId: ID::generate()->toString()),
    ] as $context) {
      self::assertSame(
        VoterInterface::ACCESS_ABSTAIN,
        $this->vote(ExploreVoter::class, 'nonOwner', ResourceAccess::View, $context),
      );
    }
  }

  #[Test]
  public function itAbstainsForAnUnknownAttributeOrSubject(): void {
    $this->bootActors();
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, true));

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(ExploreVoter::class, 'nonOwner', 'unknown.attribute', $resource));
    self::assertSame(
      VoterInterface::ACCESS_ABSTAIN,
      $this->vote(ExploreVoter::class, 'nonOwner', ResourceAccess::View, new \stdClass()),
    );
  }
}
