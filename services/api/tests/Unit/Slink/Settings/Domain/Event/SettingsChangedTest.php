<?php

declare(strict_types=1);

namespace Unit\Slink\Settings\Domain\Event;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Event\SettingsChanged;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\ValueObject\AbstractSettingsValueObject;
use Slink\Settings\Domain\ValueObject\Access\AccessSettings;
use Slink\Settings\Domain\ValueObject\Customization\CustomizationSettings;
use Slink\Settings\Domain\ValueObject\Demo\DemoSettings;
use Slink\Settings\Domain\ValueObject\Image\ImageSettings;
use Slink\Settings\Domain\ValueObject\Share\ShareSettings;
use Slink\Settings\Domain\ValueObject\Storage\StorageSettings;
use Slink\Settings\Domain\ValueObject\User\UserSettings;

final class SettingsChangedTest extends TestCase {
    #[Test]
    public function itShouldSerializeToPayload(): void {
        $category = SettingCategory::User;
        $settings = $this->createUserSettings();
        $event = new SettingsChanged($category, $settings);
        
        $payload = $event->toPayload();
        
        $this->assertArrayHasKey('category', $payload);
        $this->assertArrayHasKey('settings', $payload);
        $this->assertSame('user', $payload['category']);
        $this->assertIsArray($payload['settings']);
    }

    /**
     * @return array<string, array{SettingCategory, AbstractSettingsValueObject}>
     */
    public static function categoryProvider(): array {
        return [
            'user' => [SettingCategory::User, UserSettings::fromPayload([
                'approvalRequired' => true,
                'allowRegistration' => false,
                'password' => ['minLength' => 8, 'requirements' => 0],
            ])],
            'image' => [SettingCategory::Image, ImageSettings::fromPayload([
                'maxSize' => '5M',
                'stripExifMetadata' => true,
                'compressionQuality' => 85,
            ])],
            'storage' => [SettingCategory::Storage, StorageSettings::fromPayload([
                'provider' => 'local',
                'adapter' => ['local' => ['dir' => '/storage']],
            ])],
            'access' => [SettingCategory::Access, AccessSettings::fromPayload([
                'allowGuestUploads' => true,
                'allowUnauthenticatedAccess' => false,
                'requireSsl' => false,
            ])],
            'share' => [SettingCategory::Share, ShareSettings::fromPayload([
                'enableUrlShortening' => false,
                'shortUrlLength' => 12,
            ])],
            'demo' => [SettingCategory::Demo, DemoSettings::fromPayload([
                'enabled' => true,
                'demoUsername' => 'visitor',
            ])],
            'customization' => [SettingCategory::Customization, CustomizationSettings::fromPayload([
                'siteName' => 'Gallery',
                'siteDescription' => 'Shared pictures',
                'logoUrl' => '/logo.png',
            ])],
        ];
    }

    #[Test]
    #[DataProvider('categoryProvider')]
    public function itShouldHandleSerializationRoundTrip(SettingCategory $category, AbstractSettingsValueObject $settings): void {
        $payload = (new SettingsChanged($category, $settings))->toPayload();
        $deserializedEvent = SettingsChanged::fromPayload($payload);

        $this->assertSame($category, $deserializedEvent->category);
        $this->assertSame($category, $deserializedEvent->settings->getSettingsCategory());
        $this->assertEquals($settings, $deserializedEvent->settings);
    }

    private function createUserSettings(): UserSettings {
        return UserSettings::fromPayload([
            'approvalRequired' => true,
            'allowRegistration' => true,
            'allowUnauthenticatedAccess' => false,
            'password' => [
                'minLength' => 8,
                'requirements' => 0
            ]
        ]);
    }
}
