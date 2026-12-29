<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Image\Domain\Service\ImageConversionResolverInterface;
use Slink\Image\Domain\Service\ImageFileTransformerInterface;
use Slink\Image\Domain\ValueObject\ImageConversionOptions;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Transform->value - 1)]
final readonly class FormatConversionStage implements UploadStageInterface {
  public function __construct(
    private ImageConversionResolverInterface $conversionResolver,
    private ImageFileTransformerInterface $imageTransformer,
  ) {
  }

  public function appliesTo(UploadContext $context): bool {
    return $context->type() === ResourceType::Image
      && $this->conversionResolver->converts($context->file(), $context->format());
  }

  public function process(UploadContext $context): UploadContext {
    $target = $this->conversionResolver->target();
    $options = new ImageConversionOptions($target, stripMetadata: $context->stripExifMetadata());

    return $context->withFile($this->imageTransformer->convertToFormat($context->file(), $options), $target);
  }
}
