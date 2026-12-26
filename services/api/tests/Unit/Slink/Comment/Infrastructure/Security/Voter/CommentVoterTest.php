<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Comment\Infrastructure\Security\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionItemView;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Comment\Domain\Enum\CommentAccess;
use Slink\Comment\Infrastructure\Security\Voter\CommentVoter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-1217')]
#[Group('sc-1711')]
final class CommentVoterTest extends TestCase {
  use AccessSeams;
  use VisibilitySeams;

  private const string IMAGE_ID = 'image-123';
  private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440000';
  private const string NON_OWNER_ID = '660e8400-e29b-41d4-a716-446655440000';
  private const string SHARE_VIEWER_ID = '770e8400-e29b-41d4-a716-446655440000';

  private ImageRepositoryInterface&Stub $imageRepository;
  private CollectionItemRepositoryInterface&Stub $collectionItemRepository;
  private AuthorizationCheckerInterface&Stub $access;
  private Resource $resource;
  private bool $isPublic = false;

  protected function setUp(): void {
    parent::setUp();

    $this->imageRepository = $this->createStub(ImageRepositoryInterface::class);
    $this->collectionItemRepository = $this->createStub(CollectionItemRepositoryInterface::class);
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->resource = self::resourceFor(ResourceType::Image, ID::fromString(self::OWNER_ID));
  }

  private function createVoter(): CommentVoter {
    return self::assembled(
      CommentVoter::class,
      $this->imageRepository,
      $this->collectionItemRepository,
      $this->access,
      $this->visibilityAnswering($this->isPublic),
    );
  }

  private function stubAccess(bool $guestAllowed = false): void {
    $this->access->method('isGranted')->willReturnCallback(
      fn (mixed $attribute, mixed $subject = null): bool =>
        $attribute === GuestAccessVoter::GUEST_VIEW_ALLOWED && $guestAllowed
    );
  }

  private function createToken(string $userIdentifier = ''): TokenInterface&Stub {
    $token = $this->createStub(TokenInterface::class);
    $token->method('getUserIdentifier')->willReturn($userIdentifier);

    if ($userIdentifier !== '') {
      $token->method('getUser')->willReturn($this->createStub(UserInterface::class));
    } else {
      $token->method('getUser')->willReturn(null);
    }

    return $token;
  }

  private function createImageView(?string $ownerId, bool $isPublic = false): ImageView&Stub {
    $attributes = $this->createStub(ImageAttributes::class);
    $attributes->method('isPublic')->willReturn(!$isPublic);

    $image = $this->createStub(ImageView::class);
    $image->method('getAttributes')->willReturn($attributes);
    $image->method('resource')->willReturn($this->resource);
    $image
      ->method('isOwnedBy')
      ->willReturnCallback(fn (?ID $userId): bool => $ownerId !== null && $userId?->equals(ID::fromString($ownerId)) === true);

    return $image;
  }

  private function stubImage(?string $ownerId, bool $isPublic = false): void {
    $this->isPublic = $isPublic;
    $this->imageRepository->method('oneById')->willReturn($this->createImageView($ownerId, $isPublic));
  }

  private function createCollectionItem(): CollectionItemView&Stub {
    $collection = $this->createStub(CollectionView::class);
    $collection->method('getUserId')->willReturn(self::OWNER_ID);

    $item = $this->createStub(CollectionItemView::class);
    $item->method('getCollection')->willReturn($collection);

    return $item;
  }

  /**
   * @param string[] $collectionIds
   * @param string[] $sharedCollectionIds
   */
  private function stubContainingCollections(array $collectionIds, array $sharedCollectionIds = []): void {
    $this->collectionItemRepository->method('getCollectionIdsByImageIds')->willReturn([self::IMAGE_ID => $collectionIds]);
    $this->collectionItemRepository->method('findByCollectionAndItemId')->willReturn($this->createCollectionItem());

    $view = self::attribute('View');
    $resource = $this->resource;

    $this->access->method('isGranted')->willReturnCallback(
      static fn (mixed $attribute, mixed $subject = null): bool =>
        $attribute === $view
        && \array_any($sharedCollectionIds, static fn (string $id): bool => $subject == self::context($resource, collectionId: $id))
    );
  }

  #[Test]
  public function itGrantsViewToOwnerRegardlessOfVisibility(): void {
    $this->stubImage(self::OWNER_ID);

    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(self::OWNER_ID), self::IMAGE_ID, [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itGrantsViewToAuthenticatedNonOwnerWhenImageIsPublic(): void {
    $this->stubImage(self::OWNER_ID, isPublic: true);
    $this->stubAccess(guestAllowed: true);

    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(self::NON_OWNER_ID), self::IMAGE_ID, [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itGrantsViewToAnonymousWhenImageIsPublicAndUnauthenticatedAccessAllowed(): void {
    $this->stubImage(self::OWNER_ID, isPublic: true);
    $this->stubAccess(guestAllowed: true);

    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(), self::IMAGE_ID, [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itDeniesAnonymousWhenImageIsPublicButUnauthenticatedAccessDisabled(): void {
    $this->stubImage(self::OWNER_ID, isPublic: true);
    $this->stubAccess(guestAllowed: false);

    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(), self::IMAGE_ID, [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itDeniesNonOwnerWhenImageIsPrivate(): void {
    $this->stubImage(self::OWNER_ID);

    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(self::NON_OWNER_ID), self::IMAGE_ID, [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itGrantsViewToShareViewerWhenAnyContainingCollectionIsShared(): void {
    $this->stubImage(self::OWNER_ID);
    $shareViewer = $this->createToken(self::SHARE_VIEWER_ID);
    $this->stubContainingCollections(
      collectionIds: ['11111111-e29b-41d4-a716-446655440000', '22222222-e29b-41d4-a716-446655440000', '33333333-e29b-41d4-a716-446655440000'],
      sharedCollectionIds: ['22222222-e29b-41d4-a716-446655440000'],
    );

    $voter = $this->createVoter();

    $result = $voter->vote($shareViewer, self::IMAGE_ID, [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itDeniesViewWhenNoContainingCollectionIsShared(): void {
    $this->stubImage(self::OWNER_ID);
    $nonOwner = $this->createToken(self::NON_OWNER_ID);
    $this->stubContainingCollections(
      collectionIds: ['11111111-e29b-41d4-a716-446655440000', '22222222-e29b-41d4-a716-446655440000'],
    );

    $voter = $this->createVoter();

    $result = $voter->vote($nonOwner, self::IMAGE_ID, [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }



  #[Test]
  public function itGrantsCreateToShareViewerWhenContainingCollectionIsShared(): void {
    $this->stubImage(self::OWNER_ID);
    $shareViewer = $this->createToken(self::SHARE_VIEWER_ID);
    $this->stubContainingCollections(
      collectionIds: ['11111111-e29b-41d4-a716-446655440000'],
      sharedCollectionIds: ['11111111-e29b-41d4-a716-446655440000'],
    );

    $voter = $this->createVoter();

    $result = $voter->vote($shareViewer, self::IMAGE_ID, [CommentAccess::Create]);

    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itDeniesCreateToNonOwnerWithoutShareAccess(): void {
    $this->stubImage(self::OWNER_ID);
    $nonOwner = $this->createToken(self::NON_OWNER_ID);
    $this->stubContainingCollections(
      collectionIds: ['11111111-e29b-41d4-a716-446655440000', '22222222-e29b-41d4-a716-446655440000'],
    );

    $voter = $this->createVoter();

    $result = $voter->vote($nonOwner, self::IMAGE_ID, [CommentAccess::Create]);

    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itGrantsCreateToAnonymousShareViewerRelyingOnControllerAuthGate(): void {
    $this->stubImage(self::OWNER_ID);
    $anonymous = $this->createToken();
    $this->stubContainingCollections(
      collectionIds: ['11111111-e29b-41d4-a716-446655440000'],
      sharedCollectionIds: ['11111111-e29b-41d4-a716-446655440000'],
    );

    $voter = $this->createVoter();

    $result = $voter->vote($anonymous, self::IMAGE_ID, [CommentAccess::Create]);

    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itGrantsCreateToOwner(): void {
    $this->stubImage(self::OWNER_ID);

    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(self::OWNER_ID), self::IMAGE_ID, [CommentAccess::Create]);

    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itAbstainsForUnsupportedAttribute(): void {
    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(), self::IMAGE_ID, [self::attribute('View')]);

    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
  }

  #[Test]
  public function itAbstainsForNonStringSubject(): void {
    $voter = $this->createVoter();

    $result = $voter->vote($this->createToken(), new \stdClass(), [CommentAccess::View]);

    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
  }
}
