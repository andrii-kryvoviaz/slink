<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Policy;

use Slink\Media\Domain\Exception\FileTooLargeException;
use Slink\Media\Domain\ValueObject\Upload;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;

final readonly class SizePolicy implements UploadPolicy {
  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function check(Upload $upload): void {
    $limit = $this->configurationProvider->get('media.maxSize');

    if ($upload->size > convertSizeToBytes($limit)) {
      throw new FileTooLargeException($limit);
    }
  }
}
