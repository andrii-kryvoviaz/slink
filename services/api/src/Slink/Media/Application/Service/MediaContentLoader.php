<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service;

use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\NotFoundException;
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
    ?string $requestedFormat = null,
    array $transforms = [],
  ): MediaContent {
    $type = $media->type()->value;

    if (!$this->transformers->has($type)) {
      return $this->original($media);
    }

    return $this->transformers->get($type)->transform($media, $requestedFormat, $transforms) ?? $this->original($media);
  }

  /**
   * @throws NotFoundException
   */
  private function original(MediaView $media): MediaContent {
    $content = $this->storage->images()->read($media->key()) ?? throw new NotFoundException();

    return new MediaContent($content, $media->getMimeType());
  }
}
