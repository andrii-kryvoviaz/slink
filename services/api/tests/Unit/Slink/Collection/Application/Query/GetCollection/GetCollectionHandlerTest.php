<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Application\Query\GetCollection;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Application\Query\GetCollection\GetCollectionHandler;
use Slink\Collection\Application\Query\GetCollection\GetCollectionQuery;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\Shape\Processor;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Share\Domain\Service\OwnerShareInfoResolverInterface;
use Slink\Share\Domain\ValueObject\ShareResponse;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\Shared\Infrastructure\Serializer\SerializerFactory;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Support\AccessSeams;

#[Group('sc-1217')]
final class GetCollectionHandlerTest extends TestCase {
  use AccessSeams;

  private CollectionRepositoryInterface&Stub $collectionRepository;
  private OwnerShareInfoResolverInterface&Stub $ownerShareInfoResolver;
  private AuthorizationCheckerInterface&Stub $access;
  private ShapeInterface&Stub $shape;

  protected function setUp(): void {
    parent::setUp();

    $this->collectionRepository = $this->createStub(CollectionRepositoryInterface::class);
    $this->ownerShareInfoResolver = $this->createStub(OwnerShareInfoResolverInterface::class);
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->shape = $this->createStub(ShapeInterface::class);
  }

  private function createHandler(): GetCollectionHandler {
    return new GetCollectionHandler(
      $this->collectionRepository,
      new Processor([$this->shape], $this->createStub(ItemRepositoryInterface::class), SerializerFactory::create(), $this->createStub(VisibilityInterface::class)),
      $this->ownerShareInfoResolver,
      $this->access,
      SerializerFactory::create(),
    );
  }

  private function createCollection(string $ownerId, string $collectionId = 'collection-id'): CollectionView&Stub {
    $collection = $this->createStub(CollectionView::class);
    $collection->method('getUuid')->willReturn($collectionId);
    $collection->method('getUserId')->willReturn($ownerId);
    $this->shape->method('shapes')->willReturn([$collectionId => ['id' => $collectionId, 'owner' => ['id' => $ownerId]]]);

    return $collection;
  }

  private function createShareResponse(string $shareId = 'share-id', string $shareUrl = 'https://example.com/c/abc'): ShareResponse {
    $share = $this->createStub(ShareView::class);
    $share->method('getId')->willReturn($shareId);
    $share->method('getResourceType')->willReturn(ResourceType::Collection);
    $share->method('getExpiresAt')->willReturn(null);

    return ShareResponse::fromShare($share, $shareUrl);
  }

  #[Test]
  public function itReturnsNullWhenCollectionNotFound(): void {
    $this->collectionRepository->method('findById')->willReturn(null);

    $handler = $this->createHandler();
    $result = $handler(new GetCollectionQuery('missing-id'), Audience::member(ID::fromString('user-id')));

    $this->assertNull($result);
  }

  #[Test]
  public function itReturnsNullWhenUnpublishedShareAndNonOwner(): void {
    $ownerId = '550e8400-e29b-41d4-a716-446655440000';
    $requesterId = '660e8400-e29b-41d4-a716-446655440000';

    $collection = $this->createCollection($ownerId);
    $this->collectionRepository->method('findById')->willReturn($collection);
    $this->access->method('isGranted')->willReturn(false);

    $handler = $this->createHandler();
    $result = $handler(new GetCollectionQuery('collection-id'), Audience::member(ID::fromString($requesterId)));

    $this->assertNull($result);
  }

  #[Test]
  public function itReturnsItemWhenPublishedShareAndNonOwner(): void {
    $ownerId = '550e8400-e29b-41d4-a716-446655440000';
    $requesterId = '660e8400-e29b-41d4-a716-446655440000';

    $collection = $this->createCollection($ownerId);
    $this->collectionRepository->method('findById')->willReturn($collection);
    $resource = self::resourceFor(ResourceType::Collection, ID::fromString($ownerId));
    $collection->method('resource')->willReturn($resource);
    $this->access->method('isGranted')
      ->willReturnMap([
        [ResourceAccess::View, $resource, null, true],
        [GuestAccessVoter::GUEST_VIEW_ALLOWED, null, null, true],
      ]);
    $this->ownerShareInfoResolver->method('resolve')->willReturn(null);

    $handler = $this->createHandler();
    $result = $handler(new GetCollectionQuery('collection-id'), Audience::member(ID::fromString($requesterId)));

    $this->assertInstanceOf(Item::class, $result);
    $this->assertIsArray($result->resource);
    $this->assertArrayHasKey('owner', $result->resource);
    $this->assertEquals(['id' => $ownerId], $result->resource['owner']);
    $this->assertArrayNotHasKey('sharing', $result->resource);
  }

  #[Test]
  public function itReturnsItemWithSharingWhenOwnerAndShareExists(): void {
    $ownerId = '550e8400-e29b-41d4-a716-446655440000';

    $collection = $this->createCollection($ownerId);
    $this->collectionRepository->method('findById')->willReturn($collection);
    $this->access->method('isGranted')->willReturn(true);

    $sharing = $this->createShareResponse('share-id', 'https://example.com/c/abc');
    $this->ownerShareInfoResolver->method('resolve')->willReturn($sharing);

    $handler = $this->createHandler();
    $result = $handler(new GetCollectionQuery('collection-id'), Audience::member(ID::fromString($ownerId)));

    $this->assertInstanceOf(Item::class, $result);
    $this->assertIsArray($result->resource);
    $this->assertArrayHasKey('sharing', $result->resource);
    $this->assertIsArray($result->resource['sharing']);
    $this->assertSame('share-id', $result->resource['sharing']['shareId']);
    $this->assertSame('https://example.com/c/abc', $result->resource['sharing']['shareUrl']);
    $this->assertSame(ResourceType::Collection->value, $result->resource['sharing']['type']);
  }
}
