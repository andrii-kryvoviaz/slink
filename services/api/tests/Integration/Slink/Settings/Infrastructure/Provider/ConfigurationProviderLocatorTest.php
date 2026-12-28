<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Settings\Infrastructure\Provider;

use PHPUnit\Framework\Attributes\Test;
use Slink\Settings\Domain\Enum\ConfigurationProvider;
use Slink\Settings\Infrastructure\Provider\ConfigurationProviderLocator;
use Slink\Settings\Infrastructure\Provider\DatabaseProvider;
use Slink\Settings\Infrastructure\Provider\ParameterBagProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ConfigurationProviderLocatorTest extends KernelTestCase {
  #[Test]
  public function itResolvesEveryConfigurationProvider(): void {
    /** @var ConfigurationProviderLocator $locator */
    $locator = self::getContainer()->get(ConfigurationProviderLocator::class);

    $resolved = [];
    foreach (ConfigurationProvider::cases() as $provider) {
      $resolved[$provider->value] = $locator->get($provider)::class;
    }

    self::assertSame(['default' => ParameterBagProvider::class, 'store' => DatabaseProvider::class], $resolved);
  }
}
