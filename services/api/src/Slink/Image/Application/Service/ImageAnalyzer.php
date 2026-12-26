<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\File\File;

#[AsTaggedItem(ResourceType::Image->value)]
final readonly class ImageAnalyzer implements ImageAnalyzerInterface, MediaAnalyzerInterface {
  public function __construct(
    private ImageCapabilityChecker $capabilityChecker,
    private ImageInspectorInterface $imageInspector
  ) {
  }

  public function analyze(File $file, Checksum $checksum): MediaMetadata {
    [$width, $height] = getimagesize($file->getPathname()) ?: [0, 0];

    return new MediaMetadata(
      $file->getSize(),
      $file->getMimeType() ?? throw new UnsupportedMediaTypeException(null),
      new Image($width, $height),
      $checksum->toString(),
    );
  }

  public function isConversionRequired(?string $mimeType): bool {
    return $this->capabilityChecker->isConversionRequired($mimeType);
  }

  public function supportsExifProfile(?string $mimeType): bool {
    return $this->capabilityChecker->supportsExifProfile($mimeType);
  }

  public function supportsResize(?string $mimeType): bool {
    return $this->capabilityChecker->supportsResize($mimeType);
  }
  
  public function requiresSanitization(?string $mimeType): bool {
    return $this->capabilityChecker->requiresSanitization($mimeType);
  }

  public function supportsFormatConversion(?string $mimeType): bool {
    return $this->capabilityChecker->supportsFormatConversion($mimeType);
  }

  public function supportsAnimation(?string $mimeType): bool {
    return $this->capabilityChecker->supportsAnimation($mimeType);
  }

  public function isAnimated(string $content): bool {
    return $this->imageInspector->getAnimatedImageInfo($content)->isAnimated();
  }
}