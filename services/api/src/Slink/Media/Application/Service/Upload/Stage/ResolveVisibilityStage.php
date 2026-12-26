<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload\Stage;

use Slink\Feed\Domain\Enum\Admission;
use Slink\Feed\Domain\Policy\ExplorePolicy;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Resolve->value)]
final readonly class ResolveVisibilityStage implements UploadStageInterface {
  public function __construct(
    private ExplorePolicy $explore,
  ) {
  }

  public function appliesTo(ResourceType $type): bool {
    return true;
  }

  public function process(UploadContext $context): UploadContext {
    $isPublic = $context->preferences()->resolveVisibility($context->requestedPublic());

    if ($this->explore->admission() === Admission::Automatic || $context->userId() === null) {
      $isPublic = true;
    }

    return $context->withVisibility($isPublic);
  }
}
