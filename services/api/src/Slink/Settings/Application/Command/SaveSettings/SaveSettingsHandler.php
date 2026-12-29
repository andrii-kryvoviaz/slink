<?php

declare(strict_types=1);

namespace Slink\Settings\Application\Command\SaveSettings;

use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Exception\SsoProviderRequiredException;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\Repository\SettingStoreRepositoryInterface;
use Slink\Settings\Domain\Specification\SignInMethodSpecificationInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;

final readonly class SaveSettingsHandler implements CommandHandlerInterface {
  private const array OPTIONAL = ['localAuthEnabled', 'allowedVideoFormats'];

  /**
   * @param SettingStoreRepositoryInterface $store
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private SettingStoreRepositoryInterface $store,
    private ConfigurationProviderInterface $configurationProvider,
    private SignInMethodSpecificationInterface $signInMethodSpecification,
  ) {
  }

  public function __invoke(SaveSettingsCommand $command): void {
    $settings = $this->store->get();

    $category = SettingCategory::from($command->getCategory());

    $data = $category->createSettingsCategoryRoot($this->withEffective($category, $command->getSettings()));

    if (!$this->signInMethodSpecification->isSatisfiedBy($data)) {
      throw new SsoProviderRequiredException();
    }

    $settings->setSettings($data);

    $this->store->store($settings);
  }

  /**
   * @param array<string, mixed> $settings
   * @return array<string, mixed>
   */
  private function withEffective(SettingCategory $category, array $settings): array {
    $effective = $this->configurationProvider->all()[$category->getCategoryKey()] ?? [];
    $sent = array_filter(
      $settings,
      static fn (mixed $value, int|string $key): bool => $value !== null || !in_array($key, self::OPTIONAL, true),
      ARRAY_FILTER_USE_BOTH,
    );

    return array_replace_recursive($effective, $sent);
  }
}
