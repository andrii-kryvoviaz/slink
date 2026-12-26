<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Media\Domain\Service\MediaInspectorInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(MediaInspectorInterface::class)]
final readonly class MediaInspector implements MediaInspectorInterface {
  public function __construct(
    private ImageCapabilityChecker $capabilityChecker,
    private ImageAnalyzerInterface $imageAnalyzer,
    private StorageInterface $storage,
  ) {
  }

  public function supportsResize(string $mimeType): bool {
    return $this->capabilityChecker->supportsResize($mimeType);
  }

  public function supportsFormatConversion(string $mimeType): bool {
    return $this->capabilityChecker->supportsFormatConversion($mimeType);
  }

  public function isAnimated(Key $key, string $mimeType): bool {
    if (!$this->capabilityChecker->supportsAnimation($mimeType)) {
      return false;
    }

    $content = $this->storage->images()->read($key);

    if ($content === null) {
      return false;
    }

    return $this->imageAnalyzer->isAnimated($content);
  }
}
