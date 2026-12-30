<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Query\GetCollectionContent;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Query\GetCollectionContent\GetCollectionContentHandler;
use Slink\Media\Application\Query\GetCollectionContent\GetCollectionContentQuery;
use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Support\AccessSeams;

#[Group('sc-1217')]
final class GetCollectionContentHandlerTest extends TestCase {
  use AccessSeams;

  private const string COLLECTION_ID = '880e8400-e29b-41d4-a716-446655440000';

  private MediaRepositoryInterface&Stub $repository;
  private AuthorizationCheckerInterface&Stub $access;
  private MediaContentLoader&Stub $loader;

  protected function setUp(): void {
    parent::setUp();

    $this->repository = $this->createStub(MediaRepositoryInterface::class);
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->loader = $this->createStub(MediaContentLoader::class);

    $this->loader->method('load')->willReturnCallback(
      static fn (MediaView $media, Variant $variant, CachePolicy $cachePolicy): Item => Item::fromStream(
        FileStream::fromString('bytes'),
        'image/jpeg',
        $cachePolicy,
      ),
    );
  }

  private function createHandler(): GetCollectionContentHandler {
    return new GetCollectionContentHandler(
      $this->repository,
      $this->access,
      $this->loader,
    );
  }

  private function createImageView(string $itemId): MediaView&Stub {
    $image = $this->createStub(MediaView::class);
    $image->method('getUuid')->willReturn($itemId);
    $image->method('getFileName')->willReturn("{$itemId}.jpg");
    $image->method('getMimeType')->willReturn('image/jpeg');
    $image->method('getAttributes')->willReturn(MediaAttributes::create($itemId, ''));
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, null));

    return $image;
  }

  #[Test]
  public function itThrowsNotFoundWhenVoterDenies(): void {
    $this->access->method('isGranted')->willReturn(false);
    $this->repository->method('oneById')->willReturn($this->createImageView('item-id'));

    $loader = $this->createMock(MediaContentLoader::class);
    $loader->expects($this->never())->method('load');

    $handler = new GetCollectionContentHandler(
      $this->repository,
      $this->access,
      $loader,
    );

    $this->expectException(NotFoundException::class);

    $handler(new GetCollectionContentQuery(self::COLLECTION_ID, 'item-id'));
  }

  #[Test]
  public function itReturnsImageWithRevocableCacheWhenVoterGrants(): void {
    $itemId = 'item-id';
    $this->access->method('isGranted')->willReturn(true);
    $this->repository->method('oneById')->willReturn($this->createImageView($itemId));

    $result = $this->createHandler()(
      new GetCollectionContentQuery(self::COLLECTION_ID, $itemId),
    );

    $this->assertInstanceOf(Item::class, $result);
    $this->assertEquals(CachePolicy::revocable(), $result->cachePolicy);
  }

  #[Test]
  public function itAsksToViewTheImageThroughTheCollectionInTheUrl(): void {
    $itemId = 'item-id';
    $imageView = $this->createImageView($itemId);

    $access = $this->createMock(AuthorizationCheckerInterface::class);
    $access
      ->expects($this->once())
      ->method('isGranted')
      ->with(
        ResourceAccess::View,
        self::context($imageView->resource(), collectionId: self::COLLECTION_ID),
      )
      ->willReturn(true);

    $this->repository->method('oneById')->willReturn($imageView);

    $handler = new GetCollectionContentHandler(
      $this->repository,
      $access,
      $this->loader,
    );

    $handler(new GetCollectionContentQuery(self::COLLECTION_ID, $itemId));
  }

  #[Test]
  public function itCallsLoaderWithMaxWidth(): void {
    $itemId = 'item-id';
    $image = $this->createImageView($itemId);

    $this->access->method('isGranted')->willReturn(true);
    $this->repository->method('oneById')->willReturn($image);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($image, new Variant(parameters: ['width' => 1920]))
      ->willReturn(Item::fromStream(FileStream::fromString('bytes'), 'image/jpeg'));

    $handler = new GetCollectionContentHandler(
      $this->repository,
      $this->access,
      $loader,
    );

    $handler(new GetCollectionContentQuery(self::COLLECTION_ID, $itemId));
  }

  #[Test]
  #[Group('sc-1026')]
  public function itPassesTheExtensionOfTheAddressOn(): void {
    $media = $this->createImageView('item-id');
    $this->access->method('isGranted')->willReturn(true);
    $this->repository->method('oneById')->willReturn($media);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($media, new Variant(parameters: ['width' => 1920]), CachePolicy::revocable(), 'webp')
      ->willReturn(Item::fromStream(FileStream::fromString('bytes'), 'image/webp'));

    $handler = new GetCollectionContentHandler($this->repository, $this->access, $loader);

    $handler(new GetCollectionContentQuery(self::COLLECTION_ID, 'item-id', 'webp'));
  }
}
