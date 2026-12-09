<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Application\Security\Viewer;

final readonly class ImageVisibilityResolver {
  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function resolveListIsPublicFilter(): ?bool {
    if ($this->configurationProvider->get('image.allowOnlyPublicImages')) {
      return null;
    }

    return true;
  }

  public function allows(ImageView $image, Viewer $viewer): bool {
    if ($viewer->owns($image)) {
      return true;
    }

    return $image->getAttributes()->isPublic();
  }
}
