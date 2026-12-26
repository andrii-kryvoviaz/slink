<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Policy;

use Slink\Feed\Domain\Enum\Admission;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;

final readonly class ExplorePolicy {
  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function admission(): Admission {
    if ($this->configurationProvider->get('image.allowOnlyPublicImages')) {
      return Admission::Automatic;
    }

    return Admission::Manual;
  }
}
