<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload\Stage;

use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Resolve->value - 1)]
final readonly class ResolveLicenseStage implements UploadStageInterface {
  public function __construct(
    /** @var ConfigurationProviderInterface<SettingsService> */
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function appliesTo(ResourceType $type): bool {
    return true;
  }

  public function process(UploadContext $context): UploadContext {
    if (!$this->configurationProvider->get('media.enableLicensing')) {
      return $context;
    }

    return $context->withLicense($context->preferences()->getDefaultLicense());
  }
}
