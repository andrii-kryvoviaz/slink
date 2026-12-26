<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Enum\ImageFormat;
use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Image->value)]
final readonly class ImageContentTransformer implements MediaContentTransformerInterface {
  public function __construct(
    private ImageAnalyzerInterface $imageAnalyzer,
    private ImageRetrievalInterface $imageRetrieval,
    private ImageSanitizerInterface $sanitizer,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function transform(MediaView $media, Variant $variant): ?MediaContent {
    $mimeType = $media->getMimeType();
    $conversion = $this->conversion($mimeType, $variant->extension);
    $sanitizes = $this->sanitizer->requiresSanitization($mimeType);

    if (!$variant->transforms() && $conversion === null && !$sanitizes) {
      return null;
    }

    $params = [];

    if ($this->imageAnalyzer->supportsResize($mimeType)) {
      $params = $variant->parameters();
    }

    if ($conversion !== null) {
      $params['format'] = $conversion->getExtension();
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

    return new MediaContent($content, $conversion?->getMimeType() ?? $mimeType);
  }

  private function conversion(string $mimeType, ?string $format): ?ImageFormat {
    $original = ImageFormat::fromMimeType($mimeType);

    if ($original === null || $format === null) {
      return null;
    }

    $target = ImageFormat::fromString($format);

    if ($target === $original) {
      return null;
    }

    return $target;
  }
}
