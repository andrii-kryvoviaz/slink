<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service;

use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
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
   * @param array<int|string, mixed> $query
   *
   * @throws InvalidArgumentException
   */
  public function variant(Format $format, ?string $extension, array $query): Variant {
    return $this->transformer($format->type())?->variant($format, $extension, $query) ?? new Variant($extension);
  }

  /**
   * @param array<int|string, mixed> $query
   *
   * @throws InvalidArgumentException
   */
  public function read(MediaView $media, ?string $extension, array $query): Variant {
    return new Variant($extension, $this->transformer($media->type())?->parameters($query) ?? []);
  }

  /**
   * @throws NotFoundException
   */
  public function load(MediaView $media, Variant $variant, CachePolicy $cachePolicy): Item {
    $content = $this->transformer($media->type())?->transform($media, $variant);

    if ($content === null) {
      return $this->original($media, $cachePolicy);
    }

    return Item::fromStream(FileStream::fromString($content->content), $content->mimeType, $cachePolicy);
  }

  private function transformer(ResourceType $type): ?MediaContentTransformerInterface {
    if (!$this->transformers->has($type->value)) {
      return null;
    }

    return $this->transformers->get($type->value);
  }

  /**
   * @throws NotFoundException
   */
  private function original(MediaView $media, CachePolicy $cachePolicy): Item {
    return Item::fromStream($this->storage->files()->stream($media->key()), $media->getMimeType(), $cachePolicy);
  }
}
