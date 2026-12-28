<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1217')]
final class ResourceAccessTest extends AccessTestCase {
  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function anExploreViewerViewsButNeverGetsTheOriginal(string $actor): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $resource = $this->imageResource($imageId);
    $path = \sprintf('/image/%s.png', $imageId);

    self::assertTrue($this->may($actor, ResourceAccess::View, $resource));
    self::assertFalse($this->may($actor, ResourceAccess::Original, $resource));
    self::assertFalse($this->may($actor, ResourceAccess::Original, self::context($resource, targetPath: $path)));
    self::assertSame(404, $this->fetch($actor, $path));
    self::assertSame(200, $this->fetch('owner', $path));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aSharedCollectionViewerViewsButNeverGetsTheOriginal(string $actor): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->sharedCollectionWith($imageId);
    $resource = $this->imageResource($imageId);
    $path = \sprintf('/image/%s.png', $imageId);

    self::assertTrue($this->may($actor, ResourceAccess::View, $resource));
    self::assertTrue($this->may($actor, ResourceAccess::View, self::context($resource, collectionId: $collectionId)));
    self::assertFalse($this->may($actor, ResourceAccess::Detail, $resource));
    self::assertFalse($this->may($actor, ResourceAccess::Original, $resource));
    self::assertFalse($this->may($actor, ResourceAccess::Original, self::context($resource, targetPath: $path)));
    self::assertSame(404, $this->fetch($actor, $path));
    self::assertSame(200, $this->fetch($actor, \sprintf('/image/collection/%s/items/%s.png', $collectionId, $imageId)));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aShareOfOneVariantOpensNeitherAnotherSizeNorTheComments(string $actor): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    [, $path] = $this->publishedImageShare($imageId, '?width=1');
    [, $otherSize] = $this->imageShare($imageId, '?width=2');
    $resource = $this->imageResource($imageId);

    self::assertTrue($this->may($actor, ResourceAccess::Original, self::context($resource, targetPath: $path)));
    self::assertFalse($this->may($actor, ResourceAccess::Original, self::context($resource, targetPath: $otherSize)));
    self::assertFalse($this->may($actor, ResourceAccess::View, $resource));
    self::assertSame(404, $this->fetch($actor, \sprintf('/media/%s/comments', $imageId)));
    self::assertSame(200, $this->fetch($actor, $path));
    self::assertSame(404, $this->fetch($actor, $otherSize));
    self::assertSame(404, $this->fetch($actor, \sprintf('/image/%s.png', $imageId)));
  }

  #[Test]
  public function aGuestIsRefusedAnImageShareEvenWhenTheImageIsOnExplore(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    [, $path] = $this->publishedImageShare($imageId);
    $resource = $this->imageResource($imageId);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForMediaShares' => true]);

    self::assertFalse($this->may('guest', ResourceAccess::Original, self::context($resource, targetPath: $path)));
    self::assertTrue($this->may('guest', ResourceAccess::View, $resource));
    self::assertSame(404, $this->fetch('guest', $path));
    self::assertSame(200, $this->fetch('nonOwner', $path));
  }

  #[Test]
  public function aGuestIsRefusedACollectionShareWhenItRequiresSignIn(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->sharedCollectionWith($imageId);
    $image = $this->imageResource($imageId);
    $collection = $this->collectionResource($collectionId);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForCollectionShares' => true]);

    self::assertFalse($this->may('guest', ResourceAccess::View, $collection));
    self::assertFalse($this->may('guest', ResourceAccess::View, $image));
    self::assertSame(404, $this->fetch('guest', \sprintf('/media/%s/comments', $imageId)));
    self::assertTrue($this->may('nonOwner', ResourceAccess::View, $collection));
    self::assertTrue($this->may('nonOwner', ResourceAccess::View, $image));
    self::assertSame(200, $this->fetch('nonOwner', \sprintf('/media/%s/comments', $imageId)));
  }

  #[Test]
  public function anUnpublishedCollectionShareOpensNeitherItemsNorComments(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->unpublishShare(
      $this->ownerToken,
      $this->createCollectionShare($this->ownerToken, $this->collectionWith($imageId)),
    );

    self::assertFalse($this->may('nonOwner', ResourceAccess::View, $this->imageResource($imageId)));
    self::assertSame(404, $this->fetch('nonOwner', \sprintf('/media/%s/comments', $imageId)));
  }

  #[Test]
  public function aGuestIsRefusedExploreWhenUnauthenticatedAccessIsOff(): void {
    $this->bootActors();
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, true));
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);

    self::assertFalse($this->may('guest', ResourceAccess::View, $resource));
    self::assertTrue($this->may('nonOwner', ResourceAccess::View, $resource));
  }

  #[Test]
  public function aNonOwnerNeverEditsDeletesTagsModeratesOrManagesItemsOfAnOwnedResource(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $collectionId = $this->sharedCollectionWith($imageId);
    [, $path] = $this->publishedImageShare($imageId);
    $image = $this->imageResource($imageId);
    $subjects = [
      $image,
      self::context($image, targetPath: $path),
      $this->collectionResource($collectionId),
      self::resourceFor(ResourceType::Video, ID::fromString($this->ownerId)),
    ];

    foreach (['nonOwner', 'guest'] as $actor) {
      foreach ($subjects as $subject) {
        foreach ([ResourceAccess::Edit, ResourceAccess::Delete, ResourceAccess::Tag, ResourceAccess::ManageItems, ResourceAccess::Moderate] as $case) {
          self::assertFalse($this->may($actor, $case, $subject), $actor . ' ' . $case->name);
        }
      }
    }
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function anImageWithoutAnOwnerIsTaggedByAnyone(string $actor): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->removeOwner($imageId);
    $resource = $this->imageResource($imageId);

    self::assertTrue($this->may($actor, ResourceAccess::Tag, $resource));
    self::assertFalse($this->may($actor, ResourceAccess::Edit, $resource));
    self::assertFalse($this->may($actor, ResourceAccess::Delete, $resource));
    self::assertFalse($this->may($actor, ResourceAccess::Moderate, $resource));
  }

  #[Test]
  public function aTypeWithoutItsOwnVoterIsOpenToItsOwnerOnly(): void {
    $this->bootActors();
    $video = self::resourceFor(ResourceType::Video, ID::fromString($this->ownerId));

    foreach (ResourceAccess::cases() as $case) {
      self::assertTrue($this->may('owner', $case, $video), $case->name);
      self::assertFalse($this->may('nonOwner', $case, $video), $case->name);
      self::assertFalse($this->may('guest', $case, $video), $case->name);
    }
  }

  #[Test]
  #[TestWith(['nonOwner', 'locked'])]
  #[TestWith(['guest', 'locked'])]
  #[TestWith(['nonOwner', 'expired'])]
  #[TestWith(['guest', 'expired'])]
  public function aPublicImageInAClosedCollectionIsViewedWithoutAPrompt(string $actor, string $state): void {
    $clock = self::mockTime();
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $this->close($this->publishedCollectionShare($this->collectionWith($imageId)), $state);
    $resource = $this->imageResource($imageId);
    $clock->sleep(2);

    self::assertTrue($this->may($actor, ResourceAccess::View, $resource));
  }

  #[Test]
  public function aPrivateImageInALockedAndAnOpenCollectionIsViewedThroughTheOpenOne(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->lockedCollectionShare($this->collectionWith($imageId));
    $this->sharedCollectionWith($imageId);

    self::assertTrue($this->may('guest', ResourceAccess::View, $this->imageResource($imageId)));
  }

  #[Test]
  public function aPrivateImageInOnlyALockedCollectionStartsTheUnlockFlow(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->lockedCollectionShare($this->collectionWith($imageId));
    $resource = $this->imageResource($imageId);

    $this->expectException(SharePasswordRequiredException::class);

    $this->may('guest', ResourceAccess::View, $resource);
  }

  #[Test]
  public function aPrivateImageInOnlyAnExpiredCollectionReportsThatItExpired(): void {
    $clock = self::mockTime();
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->close($this->publishedCollectionShare($this->collectionWith($imageId)), 'expired');
    $resource = $this->imageResource($imageId);
    $clock->sleep(2);

    $this->expectException(ShareExpiredException::class);

    $this->may('guest', ResourceAccess::View, $resource);
  }

  #[Test]
  #[TestWith(['locked'])]
  #[TestWith(['expired'])]
  public function theOwnerIsNeverStoppedByTheirOwnClosedShares(string $state): void {
    $clock = self::mockTime();
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->collectionWith($imageId);
    $this->close($this->publishedCollectionShare($collectionId), $state);
    [$shareId, $path] = $this->publishedImageShare($imageId);
    $this->close($shareId, $state);
    $image = $this->imageResource($imageId);
    $collection = $this->collectionResource($collectionId);
    $clock->sleep(2);

    $this->assertOwnerMay($image, [ResourceAccess::View, ResourceAccess::Original]);
    $this->assertOwnerMay(self::context($image, targetPath: $path), [ResourceAccess::Original]);
    $this->assertOwnerMay(self::context($image, collectionId: $collectionId), [ResourceAccess::View]);
    $this->assertOwnerMay($collection, [ResourceAccess::View, ResourceAccess::Edit, ResourceAccess::Delete, ResourceAccess::ManageItems]);
  }

  /**
   * @param list<ResourceAccess> $cases
   */
  private function assertOwnerMay(HasResource $subject, array $cases): void {
    foreach ($cases as $case) {
      self::assertTrue($this->may('owner', $case, $subject), $case->name);
    }
  }

  private function close(string $shareId, string $state): void {
    if ($state === 'locked') {
      $this->setSharePassword($this->ownerToken, $shareId, self::SHARE_PASSWORD);

      return;
    }

    $this->setShareExpiration($this->ownerToken, $shareId, $this->futureIso(1));
  }

  private function fetch(string $actor, string $path): int {
    $token = match ($actor) {
      'owner' => $this->ownerToken,
      'nonOwner' => $this->nonOwnerToken,
      default => null,
    };

    return $this->apiRequest('GET', '/api' . $path, $token);
  }
}
