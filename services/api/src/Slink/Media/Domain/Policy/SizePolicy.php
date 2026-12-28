<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Policy;

use Slink\Media\Domain\Exception\FileTooLargeException;
use Slink\Media\Domain\ValueObject\Upload;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\ValueObject\Size;

final readonly class SizePolicy implements UploadPolicy {
  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function check(Upload $upload): void {
    $limit = Size::parse($this->configurationProvider->get('media.maxSize'));

    if ($limit->isExceededBy($upload->size)) {
      throw new FileTooLargeException($limit->toString());
    }
  }
}
