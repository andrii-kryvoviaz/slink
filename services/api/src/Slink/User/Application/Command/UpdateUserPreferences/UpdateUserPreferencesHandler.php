<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\UpdateUserPreferences;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class UpdateUserPreferencesHandler implements CommandHandlerInterface {
  public function __construct(
    private UserStoreRepositoryInterface $userStore,
    private ConfigurationProviderInterface $configurationProvider,
    private NormalizerInterface $normalizer,
  ) {
  }

  public function __invoke(UpdateUserPreferencesCommand $command, string $userId): void {
    $user = $this->userStore->get(ID::fromString($userId));

    /** @var array<string, string|bool|null> $changes */
    $changes = $this->normalizer->normalize($command);

    $preferences = $user->getPreferences()->applyChanges($changes);
    $user->updatePreferences($preferences);

    if ($command->shouldSyncLicenseToImages() && $this->configurationProvider->get('image.enableLicensing')) {
      $user->syncLicense();
    }

    $this->userStore->store($user);
  }
}
