<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Application\Query\GetCollectionArchive;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveHandler;
use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveQuery;
use Slink\Collection\Domain\Enum\ItemType;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionItemView;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class GetCollectionArchiveHandlerTest extends TestCase {
  private const string COLLECTION_ID = 'collection-id';
  private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440000';

  private CollectionRepositoryInterface&Stub $collectionRepository;
  private CollectionItemRepositoryInterface&Stub $collectionItemRepository;
  private ImageRepositoryInterface&Stub $imageRepository;
  private AuthorizationCheckerInterface&Stub $access;

  protected function setUp(): void {
    $this->collectionRepository = $this->createStub(CollectionRepositoryInterface::class);
    $this->collectionItemRepository = $this->createStub(CollectionItemRepositoryInterface::class);
    $this->imageRepository = $this->createStub(ImageRepositoryInterface::class);
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->access->method('isGranted')->willReturn(true);
  }

  private function createHandler(): GetCollectionArchiveHandler {
    return new GetCollectionArchiveHandler(
      $this->collectionRepository,
      $this->collectionItemRepository,
      $this->imageRepository,
      $this->access,
    );
  }

  private function createCollection(string $name = 'Summer trip'): CollectionView&Stub {
    $collection = $this->createStub(CollectionView::class);
    $collection->method('getUserId')->willReturn(self::OWNER_ID);
    $collection->method('getName')->willReturn($name);

    return $collection;
  }

  private function createItem(ItemType $type, string $itemId): CollectionItemView&Stub {
    $item = $this->createStub(CollectionItemView::class);
    $item->method('getItemType')->willReturn($type);
    $item->method('getItemId')->willReturn($itemId);

    return $item;
  }

  private function createImage(string $id, string $fileName, bool $owned = true): ImageView&Stub {
    $image = $this->createStub(ImageView::class);
    $image->method('getUuid')->willReturn($id);
    $image->method('getFileName')->willReturn($fileName);
    $image->method('isOwnedBy')->willReturn($owned);

    return $image;
  }

  #[Test]
  public function itReturnsNullWhenCollectionDoesNotExist(): void {
    $this->collectionRepository->method('findById')->willReturn(null);

    $result = ($this->createHandler())(new GetCollectionArchiveQuery(self::COLLECTION_ID));

    $this->assertNull($result);
  }

  #[Test]
  public function itReturnsNullWhenCollectionIsNotAccessible(): void {
    $this->collectionRepository->method('findById')->willReturn($this->createCollection());

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(false);

    $handler = new GetCollectionArchiveHandler(
      $this->collectionRepository,
      $this->collectionItemRepository,
      $this->imageRepository,
      $access,
    );

    $result = ($handler)(new GetCollectionArchiveQuery(self::COLLECTION_ID));

    $this->assertNull($result);
  }

  #[Test]
  public function itReturnsNullWhenCollectionHasNoImages(): void {
    $this->collectionRepository->method('findById')->willReturn($this->createCollection());
    $this->collectionItemRepository->method('getByCollectionIdPaginated')->willReturnCallback(
      fn(string $id, int $page, int $limit): array => $page === 1
        ? [$this->createItem(ItemType::Video, 'video-id')]
        : [],
    );

    $result = ($this->createHandler())(new GetCollectionArchiveQuery(self::COLLECTION_ID));

    $this->assertNull($result);
  }

  #[Test]
  public function itReturnsNullWhenNoImageIsAvailable(): void {
    $this->collectionRepository->method('findById')->willReturn($this->createCollection());
    $this->collectionItemRepository->method('getByCollectionIdPaginated')->willReturnCallback(
      fn(string $id, int $page, int $limit): array => $page === 1
        ? [$this->createItem(ItemType::Image, 'image-1')]
        : [],
    );
    $this->imageRepository->method('findByIds')->willReturn([]);

    $result = ($this->createHandler())(new GetCollectionArchiveQuery(self::COLLECTION_ID));

    $this->assertNull($result);
  }

  #[Test]
  public function itBuildsArchiveEntriesInCollectionOrder(): void {
    $this->collectionRepository->method('findById')->willReturn($this->createCollection('Summer trip'));
    $this->collectionItemRepository->method('getByCollectionIdPaginated')->willReturnCallback(
      fn(string $id, int $page, int $limit): array => $page === 1
        ? [
          $this->createItem(ItemType::Image, 'image-2'),
          $this->createItem(ItemType::Video, 'video-1'),
          $this->createItem(ItemType::Image, 'image-1'),
        ]
        : [],
    );
    $this->imageRepository->method('findByIds')->willReturn([
      $this->createImage('image-1', 'image-1.jpg'),
      $this->createImage('image-2', 'image-2.png'),
    ]);

    $archive = ($this->createHandler())(new GetCollectionArchiveQuery(self::COLLECTION_ID));

    $this->assertNotNull($archive);
    $this->assertSame('Summer trip', $archive->getName());
    $this->assertSame(
      ['0001-image-2.png', '0002-image-1.jpg'],
      array_map(
        static fn($entry) => $entry->getArchiveFileName(),
        $archive->getEntries(),
      ),
    );
    $this->assertSame(
      ['image-2.png', 'image-1.jpg'],
      array_map(
        static fn($entry) => $entry->getStorageFileName(),
        $archive->getEntries(),
      ),
    );
  }

  #[Test]
  public function itSkipsImagesThatAreNotOwnedByTheCollectionOwner(): void {
    $this->collectionRepository->method('findById')->willReturn($this->createCollection());
    $this->collectionItemRepository->method('getByCollectionIdPaginated')->willReturnCallback(
      fn(string $id, int $page, int $limit): array => $page === 1
        ? [
          $this->createItem(ItemType::Image, 'image-1'),
          $this->createItem(ItemType::Image, 'image-2'),
        ]
        : [],
    );
    $this->imageRepository->method('findByIds')->willReturn([
      $this->createImage('image-1', 'image-1.jpg'),
      $this->createImage('image-2', 'image-2.jpg', false),
    ]);

    $archive = ($this->createHandler())(new GetCollectionArchiveQuery(self::COLLECTION_ID));

    $this->assertNotNull($archive);
    $this->assertCount(1, $archive->getEntries());
    $this->assertSame('0001-image-1.jpg', $archive->getEntries()[0]->getArchiveFileName());
  }
}
