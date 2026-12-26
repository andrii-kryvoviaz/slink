<?php

declare(strict_types=1);

namespace Unit\Slink\Settings\Application\Query\RetrieveSettings;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Application\Query\RetrieveSettings\RetrieveSettingsHandler;
use Slink\Settings\Application\Query\RetrieveSettings\RetrieveSettingsQuery;
use Slink\Settings\Domain\Enum\ConfigurationProvider;
use Slink\Settings\Infrastructure\Provider\ConfigurationProviderLocator;
use Tests\Support\MemoryProvider;

final class RetrieveSettingsHandlerTest extends TestCase {

    #[Test]
    public function itShouldRetrieveSettingsWithDefaultProvider(): void {
        $expectedSettings = [
            'user' => [
                'approvalRequired' => true,
                'allowRegistration' => false
            ],
            'image' => [
                'maxSize' => 5242880
            ]
        ];

        $query = new RetrieveSettingsQuery();

        $configurationProvider = new MemoryProvider($expectedSettings);
        $configurationLocator = $this->createMock(ConfigurationProviderLocator::class);

        $configurationLocator
            ->expects($this->once())
            ->method('get')
            ->with(ConfigurationProvider::Default)
            ->willReturn($configurationProvider);

        $handler = new RetrieveSettingsHandler($configurationLocator);
        $result = $handler->__invoke($query);

        $this->assertSame($expectedSettings, $result);
    }

    #[Test]
    public function itShouldRetrieveSettingsWithStoreProvider(): void {
        $expectedSettings = [
            'user' => [
                'approvalRequired' => false,
                'allowRegistration' => true
            ]
        ];

        $query = new RetrieveSettingsQuery('store');

        $configurationProvider = new MemoryProvider($expectedSettings);
        $configurationLocator = $this->createMock(ConfigurationProviderLocator::class);

        $configurationLocator
            ->expects($this->once())
            ->method('get')
            ->with(ConfigurationProvider::Store)
            ->willReturn($configurationProvider);

        $handler = new RetrieveSettingsHandler($configurationLocator);
        $result = $handler->__invoke($query);

        $this->assertSame($expectedSettings, $result);
    }

    #[Test]
    public function itShouldThrowExceptionForInvalidProvider(): void {
        $configurationLocator = $this->createStub(ConfigurationProviderLocator::class);
        $handler = new RetrieveSettingsHandler($configurationLocator);

        $query = new RetrieveSettingsQuery('invalid');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid configuration provider');

        $handler->__invoke($query);
    }
}
