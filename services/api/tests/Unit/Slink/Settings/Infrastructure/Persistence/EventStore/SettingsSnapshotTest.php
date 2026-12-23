<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Settings\Infrastructure\Persistence\EventStore;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Event\SettingsChanged;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Settings;
use Slink\Settings\Domain\ValueObject\Access\AccessSettings;
use Slink\Settings\Domain\ValueObject\Customization\CustomizationSettings;
use Slink\Settings\Domain\ValueObject\Image\ImageSettings;
use Slink\Settings\Domain\ValueObject\Share\ShareSettings;
use Slink\Settings\Domain\ValueObject\Storage\StorageSettings;
use Slink\Settings\Domain\ValueObject\User\UserSettings;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Encryption\EncryptionRegistry;
use Slink\Shared\Infrastructure\Encryption\EncryptionService;
use Tests\Traits\PrivatePropertyTrait;

final class SettingsSnapshotTest extends TestCase {
  use PrivatePropertyTrait;

  protected function setUp(): void {
    EncryptionRegistry::setService(new EncryptionService('test-secret-key'));
  }

  #[Test]
  public function itRestoresSettingsFromSnapshot(): void {
    $snapshot = [
      'user' => [
        'approvalRequired' => true,
        'allowRegistration' => false,
        'allowUnauthenticatedAccess' => false,
        'password' => [
          'minLength' => 10,
          'requirements' => 1
        ]
      ],
      'image' => [
        'maxSize' => '10M',
        'stripExifMetadata' => false,
        'compressionQuality' => 90,
        'allowOnlyPublicImages' => true,
        'enableDeduplication' => false,
      ],
      'storage' => [
        'provider' => 's3',
        'adapter' => [
          'local' => null,
          'smb_share' => null,
          'amazon_s3' => [
            'bucket' => 'test-bucket',
            'region' => 'us-east-1'
          ]
        ]
      ],
      'access' => [
        'allowGuestUploads' => true,
        'allowUnauthenticatedAccess' => true,
        'requireSsl' => true,
      ],
      'share' => [
        'enableUrlShortening' => true,
      ]
    ];

    $settingsId = ID::fromString(Settings::getIdReference());
    $reflection = new \ReflectionClass(Settings::class);
    $method = $reflection->getMethod('reconstituteFromSnapshotState');

    $settings = $method->invoke(null, $settingsId, $snapshot);

    $this->assertEquals('settings.global', $settings->aggregateRootId()->toString());
    
    $this->assertTrue($settings->get('user.approvalRequired'));
    $this->assertFalse($settings->get('user.allowRegistration'));
    $this->assertTrue($settings->get('access.allowUnauthenticatedAccess'));
    
    $this->assertEquals('10M', $settings->get('image.maxSize'));
    $this->assertFalse($settings->get('image.stripExifMetadata'));
    $this->assertEquals(90, $settings->get('image.compressionQuality'));
    $this->assertTrue($settings->get('image.allowOnlyPublicImages'));
    $this->assertFalse($settings->get('image.enableDeduplication'));
    
    $this->assertEquals('s3', $settings->get('storage.provider'));
    
    $this->assertTrue($settings->get('access.allowGuestUploads'));
    $this->assertTrue($settings->get('access.allowUnauthenticatedAccess'));
    $this->assertTrue($settings->get('access.requireSsl'));
  }

  #[Test]
  public function itMaintainsDataIntegrityThroughSnapshotCycle(): void {
    $originalSettings = $this->createSettingsWithData();
    
    $reflection = new \ReflectionClass($originalSettings);
    $createMethod = $reflection->getMethod('createSnapshotState');

    $snapshot = $createMethod->invoke($originalSettings);

    $this->assertEqualsCanonicalizing(['storage', 'user', 'image', 'access', 'share', 'customization'], \array_keys($snapshot));
    $this->assertNotContains(null, $snapshot);

    $settingsId = ID::fromString(Settings::getIdReference());
    $restoreMethod = $reflection->getMethod('reconstituteFromSnapshotState');

    $restoredSettings = $restoreMethod->invoke(null, $settingsId, $snapshot);

    $this->assertEquals($originalSettings->aggregateRootId(), $restoredSettings->aggregateRootId());
    
    $this->assertEquals($originalSettings->get('user.approvalRequired'), $restoredSettings->get('user.approvalRequired'));
    $this->assertEquals($originalSettings->get('user.allowRegistration'), $restoredSettings->get('user.allowRegistration'));
    $this->assertEquals($originalSettings->get('access.allowUnauthenticatedAccess'), $restoredSettings->get('access.allowUnauthenticatedAccess'));
    
    $this->assertEquals($originalSettings->get('image.maxSize'), $restoredSettings->get('image.maxSize'));
    $this->assertEquals($originalSettings->get('image.stripExifMetadata'), $restoredSettings->get('image.stripExifMetadata'));
    $this->assertEquals($originalSettings->get('image.compressionQuality'), $restoredSettings->get('image.compressionQuality'));
    $this->assertEquals($originalSettings->get('image.allowOnlyPublicImages'), $restoredSettings->get('image.allowOnlyPublicImages'));
    $this->assertEquals($originalSettings->get('image.enableDeduplication'), $restoredSettings->get('image.enableDeduplication'));
    
    $this->assertSame('s3', $restoredSettings->get('storage.provider'));
    $this->assertSame('my-bucket', $restoredSettings->get('storage.adapter.s3.bucket'));
    $this->assertSame('eu-west-1', $restoredSettings->get('storage.adapter.s3.region'));
    $this->assertFalse($restoredSettings->get('share.enableUrlShortening'));
    $this->assertSame('Gallery', $restoredSettings->get('customization.siteName'));
    
    $this->assertEquals($originalSettings->get('access.allowGuestUploads'), $restoredSettings->get('access.allowGuestUploads'));
    $this->assertEquals($originalSettings->get('access.allowUnauthenticatedAccess'), $restoredSettings->get('access.allowUnauthenticatedAccess'));
    $this->assertEquals($originalSettings->get('access.requireSsl'), $restoredSettings->get('access.requireSsl'));
  }

  #[Test]
  #[Group('sc-1131')]
  public function itKeepsDisabledLocalAuthThroughSnapshotCycle(): void {
    $settings = $this->createSettings();
    $settings->initialize([
      UserSettings::fromPayload([
        'approvalRequired' => true,
        'allowRegistration' => true,
        'localAuthEnabled' => false,
        'password' => [
          'minLength' => 8,
          'requirements' => 0
        ]
      ]),
      $this->createImageSettings(),
      $this->createStorageSettings(),
      $this->createAccessSettings(),
      $this->createShareSettings(),
    ]);

    $reflection = new \ReflectionClass($settings);
    $snapshot = $reflection->getMethod('createSnapshotState')->invoke($settings);
    $restoredSettings = $reflection
      ->getMethod('reconstituteFromSnapshotState')
      ->invoke(null, ID::fromString(Settings::getIdReference()), $snapshot);

    $this->assertFalse($restoredSettings->get('user.localAuthEnabled'));
  }

  #[Test]
  #[Group('sc-1131')]
  public function itHandlesPartialSettingsInSnapshot(): void {
    $snapshot = [
      'user' => [
        'approvalRequired' => false,
        'allowRegistration' => true,
        'password' => [
          'minLength' => 6,
          'requirements' => 0
        ]
      ],
      'image' => [
        'maxSize' => '5M',
        'stripExifMetadata' => true,
        'compressionQuality' => 85,
        'allowOnlyPublicImages' => false,
        'enableDeduplication' => true,
      ],
      'storage' => [
        'provider' => 'local',
        'adapter' => [
          'local' => [
            'dir' => '/storage'
          ],
          'smb_share' => null,
          'amazon_s3' => null
        ]
      ],
      'access' => [
        'allowGuestUploads' => false,
        'allowUnauthenticatedAccess' => true,
        'requireSsl' => false,
      ],
      'share' => [
        'enableUrlShortening' => true,
      ]
    ];

    $settingsId = ID::fromString(Settings::getIdReference());
    $reflection = new \ReflectionClass(Settings::class);
    $method = $reflection->getMethod('reconstituteFromSnapshotState');

    $settings = $method->invoke(null, $settingsId, $snapshot);

    $this->assertEquals('settings.global', $settings->aggregateRootId()->toString());
    
    $this->assertFalse($settings->get('user.approvalRequired'));
    $this->assertTrue($settings->get('user.allowRegistration'));
    $this->assertTrue($settings->get('user.localAuthEnabled'));
    $this->assertTrue($settings->get('access.allowUnauthenticatedAccess'));
    
    $this->assertEquals('5M', $settings->get('image.maxSize'));
    $this->assertEquals('local', $settings->get('storage.provider'));
    $this->assertFalse($settings->get('access.allowGuestUploads'));
  }

  #[Test]
  public function itThrowsForUntouchedCategoryAfterEventReplay(): void {
    $settings = $this->reconstituteFromAccessOnlyStream();

    $this->assertTrue($settings->get('access.allowGuestUploads'));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Invalid Settings key');

    $settings->get('storage.provider');
  }

  #[Test]
  public function itKeepsSparseSnapshotStableThroughRestoreCycle(): void {
    $settings = $this->reconstituteFromAccessOnlyStream();

    $reflection = new \ReflectionClass(Settings::class);
    $createMethod = $reflection->getMethod('createSnapshotState');
    $restoreMethod = $reflection->getMethod('reconstituteFromSnapshotState');

    $snapshot = $createMethod->invoke($settings);

    $settingsId = ID::fromString(Settings::getIdReference());
    $restored = $restoreMethod->invoke(null, $settingsId, $snapshot);

    $this->assertTrue($restored->get('access.allowGuestUploads'));

    $secondSnapshot = $createMethod->invoke($restored);

    $this->assertEquals($snapshot, $secondSnapshot);
    $this->assertNull($secondSnapshot['storage']);
    $this->assertNull($secondSnapshot['user']);
    $this->assertNull($secondSnapshot['image']);
    $this->assertNull($secondSnapshot['share']);
  }

  private function reconstituteFromAccessOnlyStream(): Settings {
    $accessSettings = AccessSettings::fromPayload(['allowGuestUploads' => true]);
    $event = new SettingsChanged(SettingCategory::Access, $accessSettings);

    $settings = $this->createSettings();
    $settings->applySettingsChanged($event);

    return $settings;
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

    $settings->initialize([
      $this->createUserSettings(),
      $this->createImageSettings(),
      StorageSettings::fromPayload([
        'provider' => 's3',
        'adapter' => [
          's3' => [
            'bucket' => 'my-bucket',
            'region' => 'eu-west-1',
            'key' => 'access123',
            'secret' => 'secret456',
          ],
        ],
      ]),
      $this->createAccessSettings(),
      ShareSettings::fromPayload(['enableUrlShortening' => false]),
      CustomizationSettings::fromPayload(['siteName' => 'Gallery']),
    ]);

    return $settings;
  }

  private function createUserSettings(): UserSettings {
    return UserSettings::fromPayload([
      'approvalRequired' => true,
      'allowRegistration' => true,
      'password' => [
        'minLength' => 8,
        'requirements' => 0
      ]
    ]);
  }

  private function createImageSettings(): ImageSettings {
    return ImageSettings::fromPayload([
      'maxSize' => '5M',
      'stripExifMetadata' => true,
      'compressionQuality' => 85,
      'allowOnlyPublicImages' => false,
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

  private function createShareSettings(): ShareSettings {
    return ShareSettings::fromPayload([
      'enableUrlShortening' => true,
    ]);
  }
}