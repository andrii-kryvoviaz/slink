<?php

declare(strict_types=1);

namespace Unit\Slink\Settings\Application\Command\SaveSettings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Application\Command\SaveSettings\SaveSettingsCommand;
use Slink\Settings\Application\Command\SaveSettings\SaveSettingsHandler;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Exception\SsoProviderRequiredException;
use Slink\Settings\Domain\Repository\SettingStoreRepositoryInterface;
use Slink\Settings\Domain\Settings;
use Slink\Settings\Domain\Specification\SignInMethodSpecificationInterface;
use Slink\Settings\Domain\ValueObject\Image\ImageSettings;
use Slink\Settings\Domain\ValueObject\Storage\StorageSettings;
use Slink\Settings\Domain\ValueObject\User\UserSettings;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Infrastructure\Encryption\EncryptionRegistry;
use Slink\Shared\Infrastructure\Encryption\EncryptionService;
use Tests\Support\MemoryProvider;

final class SaveSettingsHandlerTest extends TestCase {

    #[Test]
    public function itPersistsStorageSettingsThroughCommandPath(): void {
        EncryptionRegistry::setService(new EncryptionService('test-secret-key'));

        $settingsData = ['provider' => 's3', 'adapter' => [
            'local' => null,
            'smb' => null,
            's3' => ['region' => 'us-east-1', 'bucket' => 'my-bucket', 'key' => 'access-key', 'secret' => 'secret-key', 'useCustomProvider' => false],
        ]];

        $command = new SaveSettingsCommand('storage', $settingsData);

        $captured = null;
        $settings = $this->createStub(Settings::class);
        $settings->method('setSettings')->willReturnCallback(function ($value) use (&$captured) {
            $captured = $value;
        });

        $store = $this->createStub(SettingStoreRepositoryInterface::class);
        $store->method('get')->willReturn($settings);

        (new SaveSettingsHandler($store, new MemoryProvider(), $this->signInMethodSpecification(true)))->__invoke($command);

        $this->assertInstanceOf(StorageSettings::class, $captured);
        $this->assertSame(SettingCategory::Storage, $captured->getSettingsCategory());
        $this->assertSame(StorageProvider::AmazonS3->value, $captured->toPayload()['provider']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, mixed, bool}>
     */
    public static function localAuthEnabledProvider(): iterable {
        yield 'omitted takes the effective false' => [[], false, false];
        yield 'null takes the effective false' => [['localAuthEnabled' => null], false, false];
        yield 'omitted takes the effective true' => [[], true, true];
        yield 'explicit true wins over effective false' => [['localAuthEnabled' => true], false, true];
        yield 'explicit false wins over effective true' => [['localAuthEnabled' => false], true, false];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('localAuthEnabledProvider')]
    public function itResolvesLocalAuthEnabledAgainstTheEffectiveValue(array $overrides, bool $effective, bool $expected): void {
        $command = new SaveSettingsCommand('user', [
            'approvalRequired' => false,
            'allowRegistration' => true,
            'password' => ['minLength' => 8, 'requirements' => 0],
            ...$overrides,
        ]);

        $captured = null;
        $settings = $this->createStub(Settings::class);
        $settings->method('setSettings')->willReturnCallback(function ($value) use (&$captured) {
            $captured = $value;
        });

        $store = $this->createStub(SettingStoreRepositoryInterface::class);
        $store->method('get')->willReturn($settings);

        $provider = new MemoryProvider(['user.localAuthEnabled' => $effective]);

        (new SaveSettingsHandler($store, $provider, $this->signInMethodSpecification(true)))->__invoke($command);

        $this->assertInstanceOf(UserSettings::class, $captured);
        $this->assertSame($expected, $captured->isLocalAuthEnabled());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refusedLocalAuthProvider(): iterable {
        yield 'explicit false' => [['localAuthEnabled' => false]];
        yield 'omitted with effective false' => [[]];
        yield 'null with effective false' => [['localAuthEnabled' => null]];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('refusedLocalAuthProvider')]
    public function itRefusesSettingsTheSignInMethodSpecificationRejectsAndStoresNothing(array $overrides): void {
        $command = new SaveSettingsCommand('user', [
            'approvalRequired' => false,
            'allowRegistration' => true,
            'password' => ['minLength' => 8, 'requirements' => 0],
            ...$overrides,
        ]);

        $settings = $this->createMock(Settings::class);
        $settings->expects($this->never())->method('setSettings');

        $store = $this->createMock(SettingStoreRepositoryInterface::class);
        $store->method('get')->willReturn($settings);
        $store->expects($this->never())->method('store');

        $provider = new MemoryProvider(['user.localAuthEnabled' => false]);

        $specification = $this->createMock(SignInMethodSpecificationInterface::class);
        $specification->expects($this->once())
            ->method('isSatisfiedBy')
            ->with($this->callback(fn ($data): bool => $data instanceof UserSettings && !$data->isLocalAuthEnabled()))
            ->willReturn(false);

        try {
            (new SaveSettingsHandler($store, $provider, $specification))->__invoke($command);
            $this->fail('Expected SsoProviderRequiredException');
        } catch (SsoProviderRequiredException $exception) {
            $this->assertSame('localAuthEnabled', $exception->getProperty());
        }
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, bool, class-string}>
     */
    public static function acceptedSaveProvider(): iterable {
        yield 'user omitted with effective true' => ['user', [], true, UserSettings::class];
        yield 'user null with effective true' => ['user', ['localAuthEnabled' => null], true, UserSettings::class];
        yield 'user true with effective false' => ['user', ['localAuthEnabled' => true], false, UserSettings::class];
        yield 'other category' => ['image', ['maxSize' => '10M', 'localAuthEnabled' => false], false, ImageSettings::class];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('acceptedSaveProvider')]
    public function itSavesWhatTheSignInMethodSpecificationAccepts(string $category, array $overrides, bool $effective, string $expectedClass): void {
        $command = new SaveSettingsCommand($category, [
            'approvalRequired' => false,
            'allowRegistration' => true,
            'password' => ['minLength' => 8, 'requirements' => 0],
            ...$overrides,
        ]);

        $settings = $this->createStub(Settings::class);
        $store = $this->createMock(SettingStoreRepositoryInterface::class);
        $store->method('get')->willReturn($settings);
        $store->expects($this->once())->method('store')->with($settings);

        $provider = new MemoryProvider(['user.localAuthEnabled' => $effective]);

        $specification = $this->createMock(SignInMethodSpecificationInterface::class);
        $specification->expects($this->once())
            ->method('isSatisfiedBy')
            ->with($this->isInstanceOf($expectedClass))
            ->willReturn(true);

        (new SaveSettingsHandler($store, $provider, $specification))->__invoke($command);
    }

    private function signInMethodSpecification(bool $satisfied): SignInMethodSpecificationInterface {
        $specification = $this->createStub(SignInMethodSpecificationInterface::class);
        $specification->method('isSatisfiedBy')->willReturn($satisfied);

        return $specification;
    }
}
