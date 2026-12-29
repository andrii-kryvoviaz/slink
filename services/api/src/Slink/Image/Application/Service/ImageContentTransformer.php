<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\Resizable;
use Slink\Media\Domain\Format\Sanitizable;
use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Image->value)]
final readonly class ImageContentTransformer implements MediaContentTransformerInterface {
  public function __construct(
    private ImageRetrievalInterface $imageRetrieval,
    private ImageSanitizerInterface $sanitizer,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function transform(MediaView $media, Variant $variant): ?MediaContent {
    $mimeType = $media->getMimeType();
    $format = ImageFormat::ofMime($mimeType);
    $conversion = $this->conversion($format, $variant->extension);
    $sanitizes = $format !== null && $format->is(Sanitizable::class);

    if (!$variant->transforms() && $conversion === null && !$sanitizes) {
      return null;
    }

    $params = [];

    if ($format !== null && $format->is(Resizable::class)) {
      $params = $variant->parameters();
    }

    if ($conversion !== null) {
      $params['format'] = $conversion->value;
    }

    $content = $this->imageRetrieval->getImage(ImageOptions::fromPayload([
      'fileName' => $media->getFileName(),
      'mimeType' => $mimeType,
      ...$params,
    ]));

    if ($content === null) {
      throw new NotFoundException();
    }

    if ($sanitizes) {
      $content = $this->sanitizer->sanitize($content);
    }

    return new MediaContent($content, $conversion?->mimeTypes()[0] ?? $mimeType);
  }

  private function conversion(?ImageFormat $original, ?string $extension): ?ImageFormat {
    if ($original === null || $extension === null || !$original->is(Resizable::class)) {
      return null;
    }

    $target = ImageFormat::target($extension);

    if ($target === $original) {
      return null;
    }

    return $target;
  }
}
