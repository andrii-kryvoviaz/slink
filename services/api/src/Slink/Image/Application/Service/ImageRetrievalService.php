<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Psr\Log\LoggerInterface;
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
    private LoggerInterface $logger,
  ) {
  }

  public function getImage(ImageOptions $image): ?string {
    if (!$image->isModified()) {
      return $this->storage->media()->read($image->source());
    }

    return $this->getTransformedImage($image);
  }

  private function getTransformedImage(ImageOptions $image): ?string {
    $key = $image->key();
    $cache = $this->storage->cache();

    if ($cache->has($key)) {
      return $cache->read($key);
    }

    $source = $this->storage->media()->source($image->source());

    $bytes = $this->imageTransformer->transform($source, $image);

    try {
      $cache->write($key, $bytes);
    } catch (\Exception $exception) {
      $this->logger->warning('A transformed image was not cached', ['key' => $key->toString(), 'exception' => $exception]);
    }

    return $bytes;
  }
}
