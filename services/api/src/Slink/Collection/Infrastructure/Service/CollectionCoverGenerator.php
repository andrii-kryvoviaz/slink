<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Service;

use Jcupitt\Vips\Image as VipsImage;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Collection\Domain\Service\CollageBuilderInterface;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Throwable;

#[AsAlias(CollectionCoverGeneratorInterface::class)]
final class CollectionCoverGenerator implements CollectionCoverGeneratorInterface {
  private const string COVER_FORMAT = 'avif';
  private const int MAX_IMAGES = 5;

  public function __construct(
    private readonly StorageInterface $storage,
    private readonly ImageRepositoryInterface $imageRepository,
    private readonly CollageBuilderInterface $collageBuilder,
    private readonly ItemRepositoryInterface $items,
  ) {
  }

  /**
   * @param string[] $imageIds
   */
  public function getCoverUrl(string $collectionId, array $imageIds): ?string {
    if (empty($imageIds)) {
      return null;
    }

    return sprintf('/api/collections/%s/cover', $collectionId);
  }

  public function getCoverUrlsByIds(array $collectionIds): array {
    if ($collectionIds === []) {
      return [];
    }

    $firstImages = $this->items->getFirstImageIdsByCollectionIds($collectionIds, 1);

    $urls = [];
    foreach ($collectionIds as $collectionId) {
      $urls[$collectionId] = $this->getCoverUrl($collectionId, $firstImages[$collectionId] ?? []);
    }

    return $urls;
  }

  /**
   * @param string[] $imageIds
   */
  public function getCoverContent(string $collectionId, array $imageIds): ?string {
    if (empty($imageIds)) {
      return null;
    }

    $imageIds = array_slice($imageIds, 0, self::MAX_IMAGES);
    $complete = $this->key($collectionId)->variant(hash('xxh128', implode(',', $imageIds)));
    $incomplete = $complete->variant(Clock::get()->now()->format('YmdH'));

    return $this->storage->cache()->read($complete)
      ?? $this->storage->cache()->read($incomplete)
      ?? $this->generateAndCache($collectionId, $imageIds, $complete, $incomplete);
  }

  public function invalidateCover(string $collectionId): void {
    $key = $this->key($collectionId);

    try {
      $this->storage->cache()->delete($key);
      $this->storage->cache()->purge($key);
    } catch (Throwable) {
      return;
    }
  }

  /**
   * @param string[] $imageIds
   */
  private function generateAndCache(string $collectionId, array $imageIds, Key $complete, Key $incomplete): ?string {
    $files = $this->readFiles($imageIds);
    $content = $this->collageBuilder->build($this->decodeImages($files));

    if ($content === null) {
      return null;
    }

    $key = $complete;

    if (in_array(null, $files, true)) {
      $key = $incomplete;
    }

    try {
      $this->invalidateCover($collectionId);
      $this->storage->cache()->write($key, $content);
    } catch (Throwable) {
    }

    return $content;
  }

  /**
   * @param string[] $imageIds
   * @return list<?string>
   */
  private function readFiles(array $imageIds): array {
    $files = [];

    foreach ($imageIds as $imageId) {
      $image = $this->find($imageId);

      if ($image === null) {
        continue;
      }

      if (str_starts_with($image->getMimeType(), 'image/svg')) {
        continue;
      }

      $files[] = $this->readFile($image);
    }

    return $files;
  }

  private function find(string $imageId): ?MediaView {
    try {
      return $this->imageRepository->oneById($imageId);
    } catch (NotFoundException) {
      return null;
    }
  }

  private function readFile(MediaView $image): ?string {
    try {
      return $this->storage->images()->read($image->key());
    } catch (Throwable) {
      return null;
    }
  }

  /**
   * @param list<?string> $files
   * @return list<VipsImage>
   */
  private function decodeImages(array $files): array {
    $images = [];

    foreach ($files as $file) {
      if ($file === null) {
        continue;
      }

      try {
        $images[] = VipsImage::newFromBuffer($file);
      } catch (Throwable) {
        continue;
      }
    }

    return $images;
  }

  private function key(string $collectionId): Key {
    return Key::of($collectionId, self::COVER_FORMAT);
  }
}
