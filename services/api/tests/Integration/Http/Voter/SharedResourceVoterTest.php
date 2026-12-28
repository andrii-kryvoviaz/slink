<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\HasResource;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Slink\Share\Infrastructure\Security\Voter\SharedResourceVoter;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[Group('sc-1217')]
final class SharedResourceVoterTest extends AccessTestCase {
  #[Test]
  #[TestWith(['nonOwner', false])]
  #[TestWith(['guest', false])]
  #[TestWith(['nonOwner', true])]
  #[TestWith(['guest', true])]
  public function anImageShareOpensTheOriginalAtItsPathAndNothingMore(string $actor, bool $isPublic): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, $isPublic);
    [, $path] = $this->publishedImageShare($imageId);
    $resource = $this->imageResource($imageId);

    self::assertSame(\sprintf('/media/%s.png', $imageId), $path);
    self::assertSame([ResourceAccess::Original], $this->grantedBy(SharedResourceVoter::class, $actor, self::context($resource, targetPath: $path)));
    self::assertSame([], $this->grantedBy(SharedResourceVoter::class, $actor, $resource));
  }

  #[Test]
  public function aVariantShareOpensThatVariantOnly(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    [, $path] = $this->publishedImageShare($imageId, '?width=1');
    [, $otherSize] = $this->imageShare($imageId, '?width=2');
    $resource = $this->imageResource($imageId);

    self::assertStringStartsWith(\sprintf('/media/%s.png?width=1', $imageId), $path);
    self::assertTrue($this->opensOriginal('nonOwner', self::context($resource, targetPath: $path)));
    self::assertFalse($this->opensOriginal('nonOwner', self::context($resource, targetPath: $otherSize)));
    self::assertFalse($this->opensOriginal('nonOwner', self::context($resource, targetPath: \sprintf('/media/%s.png', $imageId))));
    self::assertFalse($this->opensOriginal('nonOwner', $resource));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aPublicImageWithoutAShareKeepsItsOriginalClosed(string $actor): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $resource = $this->imageResource($imageId);

    self::assertFalse($this->opensOriginal($actor, $resource));
    self::assertFalse($this->opensOriginal($actor, self::context($resource, targetPath: \sprintf('/image/%s.png', $imageId))));
  }

  #[Test]
  public function theShareOfAnotherResourceOpensNothing(): void {
    $this->bootActors();
    $shared = $this->uploadImage($this->ownerToken, false);
    [, $path] = $this->publishedImageShare($shared);
    $other = $this->imageResource($this->uploadImage($this->ownerToken, false));

    self::assertFalse($this->opensOriginal('nonOwner', self::context($other, targetPath: $path)));
  }

  #[Test]
  public function anUnpublishedImageShareOpensNothing(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    [, $path] = $this->imageShare($imageId);

    self::assertFalse($this->opensOriginal('nonOwner', self::context($this->imageResource($imageId), targetPath: $path)));
  }

  #[Test]
  public function aLockedImageShareAsksForItsPassword(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    [$shareId, $path] = $this->publishedImageShare($imageId);
    $this->setSharePassword($this->ownerToken, $shareId, self::SHARE_PASSWORD);
    $context = self::context($this->imageResource($imageId), targetPath: $path);

    $this->expectException(SharePasswordRequiredException::class);

    $this->opensOriginal('nonOwner', $context);
  }

  #[Test]
  public function anExpiredImageShareReportsThatItExpired(): void {
    $clock = self::mockTime();
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    [$shareId, $path] = $this->publishedImageShare($imageId);
    $this->setShareExpiration($this->ownerToken, $shareId, $this->futureIso(1));
    $context = self::context($this->imageResource($imageId), targetPath: $path);
    $clock->sleep(2);

    $this->expectException(ShareExpiredException::class);

    $this->opensOriginal('nonOwner', $context);
  }

  #[Test]
  public function aGuestIsRefusedAnImageShareWhenMediaSharesRequireSignIn(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);
    [, $path] = $this->publishedImageShare($imageId);
    $context = self::context($this->imageResource($imageId), targetPath: $path);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForMediaShares' => true]);

    self::assertFalse($this->opensOriginal('guest', $context));
    self::assertTrue($this->opensOriginal('nonOwner', $context));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aCollectionShareOpensTheViewOfItsCollectionOnly(string $actor): void {
    $this->bootActors();
    $shared = $this->collectionResource($this->sharedCollectionWith());
    $other = $this->collectionResource($this->collectionWith());

    self::assertSame([ResourceAccess::View], $this->grantedBy(SharedResourceVoter::class, $actor, $shared));
    self::assertSame([], $this->grantedBy(SharedResourceVoter::class, $actor, $other));
  }

  #[Test]
  public function anUnpublishedCollectionShareOpensNothing(): void {
    $this->bootActors();
    $collectionId = $this->collectionWith();
    $this->unpublishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

    self::assertSame([], $this->grantedBy(SharedResourceVoter::class, 'nonOwner', $this->collectionResource($collectionId)));
  }

  #[Test]
  public function aLockedCollectionShareAsksForItsPassword(): void {
    $this->bootActors();
    $collectionId = $this->collectionWith();
    $this->lockedCollectionShare($collectionId);
    $resource = $this->collectionResource($collectionId);

    $this->expectException(SharePasswordRequiredException::class);

    $this->vote(SharedResourceVoter::class, 'nonOwner', ResourceAccess::View, $resource);
  }

  #[Test]
  public function anExpiredCollectionShareReportsThatItExpired(): void {
    $clock = self::mockTime();
    $this->bootActors();
    $collectionId = $this->collectionWith();
    $this->setShareExpiration($this->ownerToken, $this->publishedCollectionShare($collectionId), $this->futureIso(1));
    $resource = $this->collectionResource($collectionId);
    $clock->sleep(2);

    $this->expectException(ShareExpiredException::class);

    $this->vote(SharedResourceVoter::class, 'nonOwner', ResourceAccess::View, $resource);
  }

  #[Test]
  public function aGuestIsRefusedACollectionShareBeforeAnyPasswordPromptWhenItRequiresSignIn(): void {
    $this->bootActors();
    $collectionId = $this->collectionWith();
    $this->lockedCollectionShare($collectionId);
    $resource = $this->collectionResource($collectionId);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForCollectionShares' => true]);

    self::assertSame([], $this->grantedBy(SharedResourceVoter::class, 'guest', $resource));
  }

  #[Test]
  public function eachShareTypeHasItsOwnGuestGate(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);
    [, $path] = $this->publishedImageShare($imageId);
    $image = self::context($this->imageResource($imageId), targetPath: $path);
    $collection = $this->collectionResource($this->sharedCollectionWith());

    $this->setAccessSettings(['requireAuthForCollectionShares' => true]);
    self::assertTrue($this->opensOriginal('guest', $image));
    self::assertSame([], $this->grantedBy(SharedResourceVoter::class, 'guest', $collection));
    self::assertSame([ResourceAccess::View], $this->grantedBy(SharedResourceVoter::class, 'nonOwner', $collection));

    $this->setAccessSettings(['requireAuthForMediaShares' => true]);
    self::assertFalse($this->opensOriginal('guest', $image));
    self::assertSame([ResourceAccess::View], $this->grantedBy(SharedResourceVoter::class, 'guest', $collection));
  }

  #[Test]
  public function aTypeThatCannotBeSharedIsNotOpened(): void {
    $this->bootActors();

    self::assertSame([], $this->grantedBy(SharedResourceVoter::class, 'nonOwner', self::resourceFor(ResourceType::Video, ID::generate())));
  }

  #[Test]
  public function itAbstainsForAnUnknownAttributeOrSubject(): void {
    $this->bootActors();
    $resource = $this->collectionResource($this->sharedCollectionWith());

    self::assertSame(
      VoterInterface::ACCESS_ABSTAIN,
      $this->vote(SharedResourceVoter::class, 'nonOwner', 'unknown.attribute', $resource),
    );
    self::assertSame(
      VoterInterface::ACCESS_ABSTAIN,
      $this->vote(SharedResourceVoter::class, 'nonOwner', ResourceAccess::View, new \stdClass()),
    );
  }

  private function opensOriginal(string $actor, HasResource $subject): bool {
    return $this->vote(SharedResourceVoter::class, $actor, ResourceAccess::Original, $subject) === VoterInterface::ACCESS_GRANTED;
  }
}
