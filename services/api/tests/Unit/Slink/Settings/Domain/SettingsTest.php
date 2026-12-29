<?php

declare(strict_types=1);

namespace Unit\Slink\Settings\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Event\SettingsChanged;
use Slink\Settings\Domain\Exception\InvalidSettingsException;
use Slink\Settings\Domain\Settings;
use Slink\Settings\Domain\ValueObject\AbstractSettingsValueObject;
use Slink\Settings\Domain\ValueObject\Access\AccessSettings;
use Slink\Settings\Domain\ValueObject\User\UserSettings;
use Slink\Settings\Domain\ValueObject\User\PasswordSettings;
use Slink\Settings\Domain\ValueObject\Image\ImageSettings;
use Slink\Settings\Domain\ValueObject\Storage\StorageSettings;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Traits\PrivatePropertyTrait;

#[Group('sc-1227')]
final class SettingsTest extends TestCase {
    use PrivatePropertyTrait;

    #[Test]
    public function itShouldInitializeWithValidSettingsValueObjects(): void {
        $settings = $this->createSettings();
        $userSettings = $this->createUserSettings();
        $imageSettings = $this->createImageSettings();
        $mediaSettings = $this->createMediaSettings();
        $storageSettings = $this->createStorageSettings();
        $accessSettings = $this->createAccessSettings();
        
        $settings->initialize([$userSettings, $imageSettings, $mediaSettings, $storageSettings, $accessSettings]);
        
        $this->assertSame($userSettings, $this->getPrivateProperty($settings, 'user'));
        $this->assertSame($imageSettings, $this->getPrivateProperty($settings, 'image'));
        $this->assertSame($mediaSettings, $this->getPrivateProperty($settings, 'media'));
        $this->assertSame($storageSettings, $this->getPrivateProperty($settings, 'storage'));
        $this->assertSame($accessSettings, $this->getPrivateProperty($settings, 'access'));
    }

    #[Test]
    public function itShouldThrowExceptionWhenInitializingWithInvalidValueObject(): void {
        $settings = $this->createSettings();
        $invalidObject = new \stdClass();
        
        $this->expectException(InvalidSettingsException::class);
        $this->expectExceptionMessage('Invalid Settings Value Object provided');
        
        /** @phpstan-ignore-next-line */
        $settings->initialize([$invalidObject]);
    }

    #[Test]
    #[TestWith(['user.approvalRequired', true])]
    #[TestWith(['user.password.minLength', 8])]
    public function itShouldGetNestedSettingValue(string $key, mixed $expected): void {
        $this->assertSame($expected, $this->createSettingsWithData()->get($key));
    }

    #[Test]
    #[TestWith(['nonexistent.key'], 'unknown category')]
    #[TestWith(['user.nonexistent'], 'unknown setting')]
    #[TestWith(['share.enableUrlShortening'], 'uninitialized category')]
    public function itShouldThrowExceptionForInvalidKey(string $key): void {
        $settings = $this->createSettingsWithData();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid Settings key');

        $settings->get($key);
    }

    #[Test]
    public function itShouldSetSettingsAndRecordEvent(): void {
        $settings = $this->createSettingsWithData();
        $newUserSettings = $this->createUserSettings(false, false, true);
        
        $settings->setSettings($newUserSettings);
        
        $events = $settings->releaseEvents();
        $this->assertCount(1, $events);
        
        $event = $events[0];
        $this->assertInstanceOf(SettingsChanged::class, $event);
        $this->assertSame(SettingCategory::User, $event->category);
        $this->assertSame($newUserSettings, $event->settings);
    }

    #[Test]
    public function itShouldApplySettingsChangedEvent(): void {
        $settings = $this->createSettingsWithData();
        $newUserSettings = $this->createUserSettings(false, false, true);
        $event = new SettingsChanged(SettingCategory::User, $newUserSettings);
        
        $settings->applySettingsChanged($event);
        
        $appliedSettings = $this->getPrivateProperty($settings, 'user');
        $this->assertSame($newUserSettings, $appliedSettings);
    }

    #[Test]
    #[Group('sc-1181')]
    public function itHydratesEachCategoryFromItsViewArray(): void {
        $settings = $this->hydrate([
            'storage' => ['provider' => 'local', 'adapter' => ['local' => ['dir' => '/storage']]],
            'user' => ['allowRegistration' => false, 'password' => ['minLength' => 11, 'requirements' => 3]],
            'image' => ['compressionQuality' => 66],
            'media' => ['maxSize' => '7M'],
            'access' => ['allowGuestUploads' => true],
            'share' => ['shortUrlLength' => 12],
            'customization' => ['siteName' => 'From the view'],
        ]);

        $this->assertSame(Settings::getIdReference(), $settings->aggregateRootId()->toString());
        $this->assertSame('local', $settings->get('storage.provider'));
        $this->assertFalse($settings->get('user.allowRegistration'));
        $this->assertSame(11, $settings->get('user.password.minLength'));
        $this->assertSame(66, $settings->get('image.compressionQuality'));
        $this->assertSame('7M', $settings->get('media.maxSize'));
        $this->assertTrue($settings->get('access.allowGuestUploads'));
        $this->assertSame(12, $settings->get('share.shortUrlLength'));
        $this->assertSame('From the view', $settings->get('customization.siteName'));
    }

    #[Test]
    #[Group('sc-1181')]
    public function itHydratesACategoryWithoutRowsAsNull(): void {
        $settings = $this->hydrate([
            'storage' => null,
            'user' => null,
            'image' => null,
            'media' => ['maxSize' => '7M'],
            'access' => null,
            'share' => null,
            'customization' => null,
        ]);

        $this->assertSame('7M', $settings->get('media.maxSize'));

        foreach (['storage', 'user', 'image', 'access', 'share', 'customization'] as $category) {
            $this->assertNull($this->getPrivateProperty($settings, $category), $category);
        }
    }

    #[Test]
    public function itShouldRecordAMediaSettingsChangeUnderTheMediaCategory(): void {
        $settings = $this->createSettingsWithData();
        $media = $this->createMediaSettings();

        $settings->setSettings($media);

        $events = $settings->releaseEvents();
        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf(SettingsChanged::class, $event);
        $this->assertSame(SettingCategory::from('media'), $event->category);
        $this->assertSame($media, $event->settings);
    }

    private function createSettings(): Settings {
        $reflection = new \ReflectionClass(Settings::class);
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            throw new \RuntimeException('Constructor not found');
        }

        $instance = $reflection->newInstanceWithoutConstructor();
        $constructor->invoke($instance);
        return $instance;
    }

    private function createSettingsWithData(): Settings {
        $settings = $this->createSettings();
        $userSettings = $this->createUserSettings();
        $imageSettings = $this->createImageSettings();
        $storageSettings = $this->createStorageSettings();
        $accessSettings = $this->createAccessSettings();
        
        $settings->initialize([$userSettings, $imageSettings, $storageSettings, $accessSettings]);
        
        return $settings;
    }

    private function createUserSettings(
        bool $approvalRequired = true,
        bool $allowRegistration = true,
        bool $allowUnauthenticatedAccess = false
    ): UserSettings {
        return UserSettings::fromPayload([
            'approvalRequired' => $approvalRequired,
            'allowRegistration' => $allowRegistration,
            'allowUnauthenticatedAccess' => $allowUnauthenticatedAccess,
            'password' => [
                'minLength' => 8,
                'requirements' => 0
            ]
        ]);
    }

    private function createImageSettings(): ImageSettings {
        return ImageSettings::fromPayload([
            'stripExifMetadata' => true,
            'compressionQuality' => 85,
        ]);
    }

    /**
     * @param array<string, array<string, mixed>|null> $categories
     */
    private function hydrate(array $categories): Settings {
        return Settings::fromView(...$categories);
    }

    private function createMediaSettings(): AbstractSettingsValueObject {
        return SettingCategory::from('media')->createSettingsCategoryRoot([
            'maxSize' => '5M',
            'allowOnlyPublicMedia' => false,
            'enableDeduplication' => true,
        ]);
    }

    private function createAccessSettings(): AccessSettings {
        return AccessSettings::fromPayload([
            'allowGuestUploads' => false,
            'allowUnauthenticatedAccess' => false,
            'requireSsl' => false,
        ]);
    }

    private function createStorageSettings(): StorageSettings {
        return StorageSettings::fromPayload([
            'provider' => 'local',
            'adapter' => [
                'local' => [
                    'dir' => '/storage'
                ],
                'smb_share' => null,
                'amazon_s3' => null
            ]
        ]);
    }
}
