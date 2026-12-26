<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service;

use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;

readonly class MediaContentLoader {
  /**
   * @param ServiceProviderInterface<MediaContentTransformerInterface> $transformers
   */
  public function __construct(
    #[AutowireLocator(MediaContentTransformerInterface::class)]
    private ServiceProviderInterface $transformers,
    private StorageInterface $storage,
  ) {
  }

  /**
   * @param array<string, mixed> $transforms
   * @throws NotFoundException
   */
  public function load(
    MediaView $media,
    ?string $requestedFormat,
    array $transforms,
    CachePolicy $cachePolicy,
  ): Item {
    $type = $media->type()->value;

    if (!$this->transformers->has($type)) {
      return $this->original($media, $cachePolicy);
    }

    $content = $this->transformers->get($type)->transform($media, $requestedFormat, $transforms);

    if ($content === null) {
      return $this->original($media, $cachePolicy);
    }

    return Item::fromStream(FileStream::fromString($content->content), $content->mimeType, $cachePolicy);
  }

  /**
   * @throws NotFoundException
   */
  private function original(MediaView $media, CachePolicy $cachePolicy): Item {
    return Item::fromStream($this->storage->images()->stream($media->key()), $media->getMimeType(), $cachePolicy);
  }
}
