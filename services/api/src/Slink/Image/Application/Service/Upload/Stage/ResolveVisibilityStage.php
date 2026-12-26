<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service\Upload\Stage;

use Slink\Feed\Domain\Enum\Admission;
use Slink\Feed\Domain\Policy\ExplorePolicy;
use Slink\Image\Application\Service\Upload\UploadContext;
use Slink\Image\Application\Service\Upload\UploadPhase;
use Slink\Image\Application\Service\Upload\UploadStageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Resolve->value)]
final readonly class ResolveVisibilityStage implements UploadStageInterface {
  public function __construct(
    private ExplorePolicy $explore,
  ) {
  }

  public function process(UploadContext $context): UploadContext {
    $isPublic = $context->preferences()->resolveVisibility($context->requestedPublic());

    if ($this->explore->admission() === Admission::Automatic || $context->userId() === null) {
      $isPublic = true;
    }

    return $context->withVisibility($isPublic);
  }
}
