<?php

declare(strict_types=1);

namespace Slink\Video\Application\Service;

use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Image\Domain\ValueObject\Transformation;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Enum\ViewCount;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Video->value)]
final readonly class VideoContentTransformer implements MediaContentTransformerInterface {
  public function __construct(
    private ImageRetrievalInterface $imageRetrieval,
    private StorageInterface $storage,
  ) {
  }

  public function parameters(array $query): array {
    return Transformation::fromQuery($query)->parameters();
  }

  public function variant(Format $format, ?string $extension, array $query): Variant {
    $variant = new Variant($extension, Transformation::fromQuery($query)->visible()->parameters());

    if (ImageFormat::resizable((string) $extension) !== null) {
      return $variant;
    }

    if ($variant->converts() && VideoFormat::tryFrom($variant->extension) !== $format) {
      throw new InvalidArgumentException('This file is not available in this format.', 'format');
    }

    if ($variant->parameters !== []) {
      throw new InvalidArgumentException('Only the poster of a video can be changed.', array_key_first($variant->parameters));
    }

    return $variant;
  }

  /**
   * @throws NotFoundException
   */
  public function transform(MediaView $media, Variant $variant): ?MediaContent {
    $format = ImageFormat::resizable((string) $variant->extension);

    if ($format === null) {
      return null;
    }

    $poster = $media->previewFileName();

    if (!$this->storage->files()->has(Key::parse($poster))) {
      throw new NotFoundException();
    }

    $payload = [
      'fileName' => $poster,
      'mimeType' => ImageFormat::WebP->mimeTypes()[0],
      ...$variant->parameters,
    ];

    if ($format !== ImageFormat::WebP) {
      $payload['format'] = $format->value;
    }

    $content = $this->imageRetrieval->getImage(ImageOptions::fromPayload($payload));

    if ($content === null) {
      throw new NotFoundException();
    }

    return new MediaContent($content, $format->mimeTypes()[0], ViewCount::Skipped);
  }
}
