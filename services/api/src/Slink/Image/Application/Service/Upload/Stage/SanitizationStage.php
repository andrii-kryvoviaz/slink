<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Media\Domain\Format\Sanitizable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Transform->value)]
final readonly class SanitizationStage implements UploadStageInterface {
  public function __construct(
    private ImageSanitizerInterface $sanitizer,
  ) {
  }

  public function appliesTo(UploadContext $context): bool {
    return $context->type() === ResourceType::Image && $context->format()->is(Sanitizable::class);
  }

  public function process(UploadContext $context): UploadContext {
    return $context->withFile($this->sanitizer->sanitizeFile($context->file()), $context->format());
  }
}
