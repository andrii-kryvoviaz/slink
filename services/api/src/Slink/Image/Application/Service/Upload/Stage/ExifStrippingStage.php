<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Image\Domain\Service\ImageFileTransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Transform->value - 2)]
final readonly class ExifStrippingStage implements UploadStageInterface {
  public function __construct(
    private ImageAnalyzerInterface $imageAnalyzer,
    private ImageFileTransformerInterface $imageTransformer,
  ) {
  }

  public function appliesTo(ResourceType $type): bool {
    return $type === ResourceType::Image;
  }

  public function process(UploadContext $context): UploadContext {
    if (!$context->stripExifMetadata()) {
      return $context;
    }

    $file = $context->file();

    if (!$this->imageAnalyzer->supportsExifProfile($file->getMimeType())) {
      return $context;
    }

    if ($this->imageAnalyzer->isConversionRequired($file->getMimeType())) {
      return $context;
    }

    return $context->withChecksum($this->imageTransformer->stripExifMetadata($file->getPathname()));
  }
}
