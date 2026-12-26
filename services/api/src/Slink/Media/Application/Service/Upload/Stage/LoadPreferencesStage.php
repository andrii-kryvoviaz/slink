<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\User\Application\Service\UserPreferencesService;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Prepare->value)]
final readonly class LoadPreferencesStage implements UploadStageInterface {
  public function __construct(
    private UserPreferencesService $preferencesService,
  ) {
  }

  public function appliesTo(ResourceType $type): bool {
    return true;
  }

  public function process(UploadContext $context): UploadContext {
    return $context->withPreferences($this->preferencesService->getForUser($context->userId()));
  }
}
