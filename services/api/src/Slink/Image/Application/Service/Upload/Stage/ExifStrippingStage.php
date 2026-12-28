<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Media\Domain\Format\Strippable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Image\Domain\Service\ImageFileTransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Transform->value - 2)]
final readonly class ExifStrippingStage implements UploadStageInterface {
  public function __construct(
    private ImageFileTransformerInterface $imageTransformer,
  ) {
  }

  public function appliesTo(UploadContext $context): bool {
    return $context->type() === ResourceType::Image
      && $context->format()->is(Strippable::class)
      && $context->stripExifMetadata();
  }

  public function process(UploadContext $context): UploadContext {
    return $context->withChecksum($this->imageTransformer->stripExifMetadata($context->file()->getPathname()));
  }
}
