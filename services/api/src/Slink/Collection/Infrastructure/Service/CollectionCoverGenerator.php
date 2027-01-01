<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Service;

use Jcupitt\Vips\Image as VipsImage;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Collection\Domain\Service\CollageBuilderInterface;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Throwable;

#[AsAlias(CollectionCoverGeneratorInterface::class)]
final class CollectionCoverGenerator implements CollectionCoverGeneratorInterface {
  private const string COVER_FORMAT = 'avif';
  private const int MAX_ITEMS = 5;

  public function __construct(
    private readonly StorageInterface $storage,
    private readonly MediaStoreRepositoryInterface $mediaStore,
    private readonly CollageBuilderInterface $collageBuilder,
    private readonly ContentRepositoryInterface $items,
  ) {
  }

  /**
   * @param string[] $mediaIds
   */
  public function getCoverUrl(string $collectionId, array $mediaIds): ?string {
    if (empty($mediaIds)) {
      return null;
    }

    return sprintf('/api/collections/%s/cover', $collectionId);
  }

  public function getCoverUrlsByIds(array $collectionIds): array {
    if ($collectionIds === []) {
      return [];
    }

    $firstMedia = $this->items->getFirstMediaIdsByCollectionIds($collectionIds, 1);

    $urls = [];
    foreach ($collectionIds as $collectionId) {
      $urls[$collectionId] = $this->getCoverUrl($collectionId, $firstMedia[$collectionId] ?? []);
    }

    return $urls;
  }

  /**
   * @param string[] $mediaIds
   */
  public function getCoverContent(string $collectionId, array $mediaIds): ?string {
    if (empty($mediaIds)) {
      return null;
    }

    $mediaIds = array_slice($mediaIds, 0, self::MAX_ITEMS);
    $complete = $this->key($collectionId)->variant(hash('xxh128', implode(',', $mediaIds)));
    $incomplete = $complete->variant(Clock::get()->now()->format('YmdH'));

    return $this->storage->cache()->read($complete)
      ?? $this->storage->cache()->read($incomplete)
      ?? $this->generateAndCache($collectionId, $mediaIds, $complete, $incomplete);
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
   * @param string[] $mediaIds
   */
  private function generateAndCache(string $collectionId, array $mediaIds, Key $complete, Key $incomplete): ?string {
    $files = $this->readFiles($mediaIds);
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
   * @param string[] $mediaIds
   * @return list<?string>
   */
  private function readFiles(array $mediaIds): array {
    $media = $this->mediaStore->getByIds(array_values($mediaIds));
    $files = [];

    foreach ($mediaIds as $mediaId) {
      if (!$media->has($mediaId)) {
        continue;
      }

      $item = $media->get($mediaId);

      if (ImageFormat::ofMime($item->getMetadata()->getMimeType()) === ImageFormat::SVG) {
        continue;
      }

      $files[] = $this->readFile($item);
    }

    return $files;
  }

  private function readFile(Media $media): ?string {
    try {
      return $this->storage->files()->read(Key::parse($media->previewFile()));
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
