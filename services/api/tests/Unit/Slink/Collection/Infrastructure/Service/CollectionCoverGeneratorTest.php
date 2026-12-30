<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Infrastructure\Service;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Collection\Domain\Service\CollageBuilderInterface;
use Slink\Collection\Infrastructure\Service\CollectionCoverGenerator;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Shared\Domain\DataStructures\HashMap;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Exception\Storage\AmazonS3Exception;

final class CollectionCoverGeneratorTest extends TestCase {
  private StoreInterface $images;
  private StoreInterface $cache;
  private MediaStoreRepositoryInterface $mediaStore;
  private CollageBuilderInterface $collageBuilder;
  private ContentRepositoryInterface $collectionItemRepository;
  private CollectionCoverGenerator $generator;

  protected function setUp(): void {
    $this->images = $this->createStub(StoreInterface::class);
    $this->cache = $this->createStub(StoreInterface::class);
    $this->mediaStore = $this->createStub(MediaStoreRepositoryInterface::class);
    $this->collageBuilder = $this->createStub(CollageBuilderInterface::class);
    $this->collectionItemRepository = $this->createStub(ContentRepositoryInterface::class);

    $this->generator = new CollectionCoverGenerator(
      $this->storage($this->images, $this->cache),
      $this->mediaStore,
      $this->collageBuilder,
      $this->collectionItemRepository,
    );
  }

  #[Test]
  public function itReturnsNullUrlWhenNoImages(): void {
    $result = $this->generator->getCoverUrl('collection-id', []);

    $this->assertNull($result);
  }

  #[Test]
  public function itReturnsCoverUrlWhenImagesExist(): void {
    $collectionId = 'collection-id';
    $imageIds = ['image-1', 'image-2'];

    $result = $this->generator->getCoverUrl($collectionId, $imageIds);

    $this->assertEquals('/api/collections/collection-id/cover', $result);
  }

  #[Test]
  public function itReturnsCoverUrlsByIdsForCollectionsWithItems(): void {
    $collectionItemRepository = $this->createMock(ContentRepositoryInterface::class);
    $collectionItemRepository
      ->expects($this->once())
      ->method('getFirstMediaIdsByCollectionIds')
      ->with(['c1', 'c2', 'c3'], 1)
      ->willReturn([
        'c1' => ['img-1'],
        'c3' => ['img-3'],
      ]);

    $generator = new CollectionCoverGenerator(
      $this->storage($this->images, $this->cache),
      $this->mediaStore,
      $this->collageBuilder,
      $collectionItemRepository,
    );

    $result = $generator->getCoverUrlsByIds(['c1', 'c2', 'c3']);

    $this->assertSame([
      'c1' => '/api/collections/c1/cover',
      'c2' => null,
      'c3' => '/api/collections/c3/cover',
    ], $result);
  }

  #[Test]
  public function itReturnsNullContentWhenNoImages(): void {
    $result = $this->generator->getCoverContent('collection-id', []);

    $this->assertNull($result);
  }

  #[Test]
  public function itReturnsCachedContentWhenAvailable(): void {
    $collectionId = 'collection-id';
    $imageIds = ['image-1'];
    $cachedContent = 'cached-binary-content';

    $this->cache
      ->method('read')
      ->willReturnCallback(fn (Key $key): ?string => $key == $this->coverKey('image-1') ? $cachedContent : null);

    $result = $this->generator->getCoverContent($collectionId, $imageIds);

    $this->assertEquals($cachedContent, $result);
  }

  #[Test]
  public function itGeneratesAndCachesWhenNotCached(): void {
    $collectionId = 'collection-id';
    $imageIds = ['image-1'];
    $imageContent = 'raw-image-bytes';
    $generatedContent = 'generated-binary-content';

    $images = $this->createStub(StoreInterface::class);
    $cache = $this->createMock(StoreInterface::class);
    $mediaStore = $this->createStub(MediaStoreRepositoryInterface::class);
    $collageBuilder = $this->createMock(CollageBuilderInterface::class);

    $cache
      ->method('read')
      ->willReturn(null);

    $mediaStore
      ->method('getByIds')
      ->willReturnMap([
        [['image-1'], new HashMap(['image-1' => $this->image('image-1.jpg', 'image/jpeg')])],
      ]);

    $images
      ->method('read')
      ->willReturnCallback(static fn (Key $key): ?string => $key == Key::parse('image-1.jpg') ? $imageContent : null);

    $collageBuilder
      ->expects($this->once())
      ->method('build')
      ->willReturn($generatedContent);

    $cache
      ->expects($this->once())
      ->method('write')
      ->with($this->coverKey('image-1'), $generatedContent);

    $generator = new CollectionCoverGenerator($this->storage($images, $cache), $mediaStore, $collageBuilder, $this->createStub(ContentRepositoryInterface::class));
    $result = $generator->getCoverContent($collectionId, $imageIds);

    $this->assertEquals($generatedContent, $result);
  }

  #[Test]
  public function itSkipsSvgImages(): void {
    $collectionId = 'collection-id';
    $imageIds = ['svg-image'];

    $images = $this->createStub(StoreInterface::class);
    $cache = $this->createMock(StoreInterface::class);
    $mediaStore = $this->createStub(MediaStoreRepositoryInterface::class);
    $collageBuilder = $this->createMock(CollageBuilderInterface::class);

    $cache
      ->method('read')
      ->willReturn(null);

    $mediaStore
      ->method('getByIds')
      ->willReturn(new HashMap(['svg-image' => $this->image('svg-image.svg', 'image/svg+xml')]));

    $collageBuilder
      ->expects($this->once())
      ->method('build')
      ->with([])
      ->willReturn(null);

    $cache
      ->expects($this->never())
      ->method('write');

    $generator = new CollectionCoverGenerator($this->storage($images, $cache), $mediaStore, $collageBuilder, $this->createStub(ContentRepositoryInterface::class));
    $result = $generator->getCoverContent($collectionId, $imageIds);

    $this->assertNull($result);
  }

  #[Test]
  #[Group('sc-1026')]
  public function itDrawsAVideoFromItsPoster(): void {
    $poster = VipsImage::black(40, 30)->writeToBuffer('.png');
    $this->images
      ->method('read')
      ->willReturnCallback(static fn (Key $key): ?string => $key == Key::parse('clip.webp') ? $poster : null);
    $this->cache->method('read')->willReturn(null);
    $this->mediaStore->method('getByIds')->willReturn(new HashMap(['clip' => $this->video('clip.mp4')]));
    $this->collageBuilder->method('build')->willReturnCallback($this->sizes(...));

    $this->assertSame('40x30', $this->generator->getCoverContent('collection-id', ['clip']));
  }

  #[Test]
  #[Group('sc-1026')]
  public function itLeavesOutAVideoWithoutItsPoster(): void {
    $picture = VipsImage::black(8, 6)->writeToBuffer('.png');
    $this->images
      ->method('read')
      ->willReturnCallback(static fn (Key $key): ?string => $key == Key::parse('image-1.jpg') ? $picture : null);
    $this->cache->method('read')->willReturn(null);
    $this->mediaStore->method('getByIds')->willReturn(new HashMap([
      'clip' => $this->video('clip.mp4'),
      'image-1' => $this->image('image-1.jpg', 'image/jpeg'),
    ]));
    $this->collageBuilder->method('build')->willReturnCallback($this->sizes(...));

    $this->assertSame('8x6', $this->generator->getCoverContent('collection-id', ['clip', 'image-1']));
  }

  #[Test]
  public function itDeletesCacheOnInvalidate(): void {
    $collectionId = 'collection-id';

    $images = $this->createStub(StoreInterface::class);
    $cache = $this->createMock(StoreInterface::class);
    $mediaStore = $this->createStub(MediaStoreRepositoryInterface::class);
    $collageBuilder = $this->createStub(CollageBuilderInterface::class);

    $cache
      ->expects($this->once())
      ->method('delete')
      ->with(Key::of('collection-id', 'avif'));

    $cache
      ->expects($this->once())
      ->method('purge')
      ->with(Key::of('collection-id', 'avif'));

    $generator = new CollectionCoverGenerator($this->storage($images, $cache), $mediaStore, $collageBuilder, $this->createStub(ContentRepositoryInterface::class));
    $generator->invalidateCover($collectionId);
  }

  #[Test]
  #[Group('sc-1723')]
  public function itInvalidatesOnAStorageThatRefusesToList(): void {
    $cache = $this->createMock(StoreInterface::class);
    $cache
      ->method('purge')
      ->willThrowException(new AmazonS3Exception('Access Denied'));
    $cache
      ->expects($this->once())
      ->method('delete')
      ->with(Key::of('collection-id', 'avif'));

    $generator = new CollectionCoverGenerator($this->storage($this->images, $cache), $this->mediaStore, $this->collageBuilder, $this->collectionItemRepository);
    $generator->invalidateCover('collection-id');
  }

  #[Test]
  #[TestWith(['delete', null])]
  #[TestWith(['write', null])]
  #[TestWith(['delete', 'raw-image-bytes'])]
  #[TestWith(['write', 'raw-image-bytes'])]
  public function itShowsACoverEvenWhenTheCacheFails(string $operation, ?string $file): void {
    $cache = $this->createStub(StoreInterface::class);
    $cache->method('read')->willReturn(null);
    $cache->method($operation)->willThrowException(new AmazonS3Exception('Service Unavailable'));
    $this->images->method('read')->willReturn($file);
    $this->mediaStore->method('getByIds')->willReturn(new HashMap(['image-1' => $this->image('image-1.jpg', 'image/jpeg')]));
    $this->collageBuilder->method('build')->willReturn('picture');

    $generator = new CollectionCoverGenerator($this->storage($this->images, $cache), $this->mediaStore, $this->collageBuilder, $this->collectionItemRepository);

    $this->assertSame('picture', $generator->getCoverContent('collection-id', ['image-1']));
  }

  #[Test]
  public function itCachesACompleteCoverOnAStorageThatRefusesToDelete(): void {
    $cache = $this->createMock(StoreInterface::class);
    $cache->method('read')->willReturn(null);
    $cache->method('delete')->willThrowException(new AmazonS3Exception('Access Denied'));
    $cache
      ->expects($this->once())
      ->method('write')
      ->with($this->coverKey('image-1'), 'picture');
    $this->images->method('read')->willReturn('raw-image-bytes');
    $this->mediaStore->method('getByIds')->willReturn(new HashMap(['image-1' => $this->image('image-1.jpg', 'image/jpeg')]));
    $this->collageBuilder->method('build')->willReturn('picture');

    $generator = new CollectionCoverGenerator($this->storage($this->images, $cache), $this->mediaStore, $this->collageBuilder, $this->collectionItemRepository);

    $this->assertSame('picture', $generator->getCoverContent('collection-id', ['image-1']));
  }

  #[Test]
  public function itLimitsImageProcessing(): void {
    $collectionId = 'collection-id';
    $imageIds = ['img-1', 'img-2', 'img-3', 'img-4', 'img-5', 'img-6', 'img-7'];

    $images = $this->createStub(StoreInterface::class);
    $cache = $this->createMock(StoreInterface::class);
    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $collageBuilder = $this->createMock(CollageBuilderInterface::class);

    $cache
      ->method('read')
      ->willReturn(null);

    $mediaStore
      ->expects($this->once())
      ->method('getByIds')
      ->with(['img-1', 'img-2', 'img-3', 'img-4', 'img-5'])
      ->willReturn(new HashMap());

    $images
      ->method('read')
      ->willReturn(null);

    $collageBuilder
      ->expects($this->once())
      ->method('build')
      ->willReturn(null);

    $cache
      ->expects($this->never())
      ->method('write');

    $generator = new CollectionCoverGenerator($this->storage($images, $cache), $mediaStore, $collageBuilder, $this->createStub(ContentRepositoryInterface::class));
    $result = $generator->getCoverContent($collectionId, $imageIds);

    $this->assertNull($result);
  }

  private function image(string $fileName, string $mimeType): Media {
    return Media::create(
      ID::generate(),
      ID::generate(),
      MediaAttributes::create($fileName, ''),
      new MediaMetadata(1024, $mimeType, new Image(new Dimensions(8, 6))),
    );
  }

  private function video(string $fileName): Media {
    return Media::create(
      ID::generate(),
      ID::generate(),
      MediaAttributes::create($fileName, ''),
      new MediaMetadata(1024, 'video/mp4', new Video(new Dimensions(40, 30), 1.5, Poster::Ready)),
    );
  }

  /**
   * @param list<VipsImage> $pictures
   */
  private function sizes(array $pictures): ?string {
    if ($pictures === []) {
      return null;
    }

    return \implode(',', \array_map(static fn (VipsImage $picture): string => $picture->width . 'x' . $picture->height, $pictures));
  }

  private function coverKey(string ...$imageIds): Key {
    return Key::of('collection-id', 'avif')->variant(\hash('xxh128', \implode(',', $imageIds)));
  }

  private function storage(StoreInterface $images, StoreInterface $cache): StorageInterface {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('files')->willReturn($images);
    $storage->method('cache')->willReturn($cache);

    return $storage;
  }
}
