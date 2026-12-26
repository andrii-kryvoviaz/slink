<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\UpdateMedia;

use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class UpdateMediaHandler implements CommandHandlerInterface {

  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   * @param MediaStoreRepositoryInterface $mediaStore
   */
  public function __construct(
    private ConfigurationProviderInterface $configurationProvider,
    private MediaStoreRepositoryInterface  $mediaStore,
    private AuthorizationCheckerInterface  $access,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(
    UpdateMediaCommand $command,
    string             $id,
    ResourceAccess     $right = ResourceAccess::Edit,
  ): void {
    $media = $this->mediaStore->get(ID::fromString($id));

    if (!$this->access->isGranted($right, $media->resource())) {
      throw new ForbiddenException();
    }

    $attributes = clone $media->getAttributes()
      ->withDescription($command->getDescription())
      ->withAlt($command->getAlt());

    $media->updateAttributes($attributes);

    if ($this->configurationProvider->get('media.enableLicensing') && $command->hasLicense()) {
      $media->updateLicense($command->getLicense());
    }

    $this->mediaStore->store($media);
  }
}
