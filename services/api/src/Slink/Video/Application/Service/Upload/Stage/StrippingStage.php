<?php

declare(strict_types=1);

namespace Slink\Video\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Media\Domain\Format\Strippable;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Video\Domain\Service\StripperInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Transform->value - 3)]
final readonly class StrippingStage implements UploadStageInterface {
  public function __construct(
    private StripperInterface $stripper,
  ) {
  }

  public function appliesTo(UploadContext $context): bool {
    return $context->format() instanceof VideoFormat
      && $context->format()->is(Strippable::class)
      && $context->stripExifMetadata();
  }

  public function process(UploadContext $context): UploadContext {
    $format = $context->format();

    if (!$format instanceof VideoFormat) {
      return $context;
    }

    return $context->withChecksum($this->stripper->strip($context->file()->getPathname(), $format));
  }
}
