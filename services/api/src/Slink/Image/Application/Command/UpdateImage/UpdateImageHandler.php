<?php

declare(strict_types=1);

namespace Slink\Image\Application\Command\UpdateImage;

use Slink\Image\Domain\Enum\ImageAccess;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class UpdateImageHandler implements CommandHandlerInterface {

  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   * @param ImageStoreRepositoryInterface $imageRepository
   */
  public function __construct(
    private ConfigurationProviderInterface $configurationProvider,
    private ImageStoreRepositoryInterface  $imageRepository,
    private AuthorizationCheckerInterface  $access,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(
    UpdateImageCommand $command,
    ?JwtUser           $user,
    string             $id
  ): void {
    $image = $this->imageRepository->get(ID::fromString($id));

    if (!$image->aggregateRootVersion()) {
      throw new NotFoundException();
    }

    if (!$this->access->isGranted(ImageAccess::Edit, $image)) {
      throw new ForbiddenException();
    }

    $isPublic = $command->getIsPublic();
    if ($this->configurationProvider->get('image.allowOnlyPublicImages')) {
      $isPublic = true;
    }

    $attributes = clone $image->getAttributes()
      ->withDescription($command->getDescription())
      ->withAlt($command->getAlt())
      ->withIsPublic($isPublic);

    $image->updateAttributes($attributes);

    if ($this->configurationProvider->get('image.enableLicensing') && $command->hasLicense()) {
      $image->updateLicense($command->getLicense());
    }

    $this->imageRepository->store($image);
  }
}
