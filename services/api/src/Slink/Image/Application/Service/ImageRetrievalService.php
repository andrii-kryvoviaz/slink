<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\Service\ImageTransformerInterface;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ImageRetrievalInterface::class)]
final readonly class ImageRetrievalService implements ImageRetrievalInterface {
  public function __construct(
    private StorageInterface $storage,
    private ImageTransformerInterface $imageTransformer,
  ) {
  }

  public function getImage(ImageOptions $image): ?string {
    if (!$image->isModified()) {
      return $this->storage->images()->read($image->source());
    }

    return $this->getTransformedImage($image);
  }

  private function getTransformedImage(ImageOptions $image): ?string {
    $key = $image->key();
    $cache = $this->storage->cache();

    if ($cache->has($key)) {
      return $cache->read($key);
    }

    $source = $this->storage->images()->source($image->source());

    $bytes = $this->imageTransformer->transform($source, $image);

    $cache->write($key, $bytes);

    return $bytes;
  }
}
