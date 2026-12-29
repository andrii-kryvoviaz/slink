<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Settings\Domain\Enum\ConfigurationProvider;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\Repository\SettingsRepositoryInterface;
use Slink\Settings\Infrastructure\Provider\ConfigurationProviderLocator;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1181')]
#[Group('sc-1227')]
final class SettingsStoreRoundTripTest extends HttpTestCase {
  use ReloadsSettings;

  private const string S3_KEY = 'plain-access-key';
  private const string S3_SECRET = 'plain-secret-key';

  /**
   * @var list<string>
   */
  private const array UNTOUCHED_CATEGORY_KEYS = [
    'storage.provider',
    'user.allowRegistration',
    'user.localAuthEnabled',
    'user.password.minLength',
    'share.enableUrlShortening',
  ];

  /**
   * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>}>
   */
  public static function everyCategoryProvider(): iterable {
    yield 'local storage with its other adapters null' => [
      'storage',
      ['provider' => 'local', 'adapter' => ['local' => ['dir' => 'images'], 'smb' => null, 's3' => null]],
      ['storage.provider' => 'local', 'storage.adapter.local.dir' => 'images'],
    ];

    yield 'user with a nested password policy' => [
      'user',
      [
        'allowRegistration' => false,
        'approvalRequired' => true,
        'localAuthEnabled' => true,
        'password' => ['minLength' => 11, 'requirements' => 3],
      ],
      [
        'user.allowRegistration' => false,
        'user.approvalRequired' => true,
        'user.password.minLength' => 11,
        'user.password.requirements' => 3,
      ],
    ];

    yield 'image' => [
      'image',
      ['stripExifMetadata' => false, 'compressionQuality' => 66],
      ['image.stripExifMetadata' => false, 'image.compressionQuality' => 66],
    ];

    yield 'media' => [
      'media',
      [
        'maxSize' => '7M',
        'chunkSize' => '4M',
        'allowedFormats' => 'png,jpeg',
        'allowOnlyPublicMedia' => true,
        'enableDeduplication' => false,
        'enableLicensing' => true,
      ],
      [
        'media.maxSize' => '7M',
        'media.chunkSize' => '4M',
        'media.allowedFormats' => 'png,jpeg',
        'media.allowOnlyPublicMedia' => true,
        'media.enableDeduplication' => false,
        'media.enableLicensing' => true,
      ],
    ];

    yield 'access' => [
      'access',
      [
        'allowGuestUploads' => true,
        'allowUnauthenticatedAccess' => false,
        'requireSsl' => false,
        'requireAuthForMediaShares' => true,
        'requireAuthForCollectionShares' => false,
      ],
      [
        'access.allowGuestUploads' => true,
        'access.allowUnauthenticatedAccess' => false,
        'access.requireAuthForMediaShares' => true,
      ],
    ];

    yield 'share' => [
      'share',
      ['enableUrlShortening' => true, 'shortUrlLength' => 12],
      ['share.enableUrlShortening' => true, 'share.shortUrlLength' => 12],
    ];

    yield 'customization with an empty logo' => [
      'customization',
      ['siteName' => 'Round trip', 'siteDescription' => 'Reloaded from rows', 'logoUrl' => ''],
      ['customization.siteName' => 'Round trip', 'customization.siteDescription' => 'Reloaded from rows'],
    ];
  }

  #[Test]
  #[Group('sc-1131')]
  public function mediaAndImageThenAccessSavedThroughTheEndpointReloadWithUntouchedCategoriesOnTheirDefaults(): void {
    $token = $this->bootAdmin();

    $this->postSettings($token, 'media', ['maxSize' => '7M']);
    $this->postSettings($token, 'image', ['compressionQuality' => 66]);
    $this->postSettings($token, 'access', [
      'allowGuestUploads' => true,
      'allowUnauthenticatedAccess' => false,
      'requireSsl' => false,
      'requireAuthForMediaShares' => false,
      'requireAuthForCollectionShares' => false,
    ]);

    $settings = $this->reloadSettings();
    self::assertSame('7M', $settings->get('media.maxSize'));
    self::assertSame(66, $settings->get('image.compressionQuality'));
    self::assertTrue($settings->get('access.allowGuestUploads'));

    $resolved = $this->configurationProvider();
    $fallback = $this->fallbackProvider();

    foreach (self::UNTOUCHED_CATEGORY_KEYS as $key) {
      $expected = $fallback->get($key);

      self::assertNotNull($expected, \sprintf('Configured default for "%s" must exist.', $key));
      self::assertSame($expected, $resolved->get($key), \sprintf('Untouched "%s" must resolve its default.', $key));
    }
  }

  /**
   * @param array<string, mixed> $payload
   * @param array<string, mixed> $expected
   */
  #[Test]
  #[DataProvider('everyCategoryProvider')]
  public function aSavedCategoryReloadsFromItsRowsAlone(string $category, array $payload, array $expected): void {
    $this->saveSettings($category, $payload);

    $settings = $this->reloadSettings();

    foreach ($expected as $key => $value) {
      self::assertSame($value, $settings->get($key), $key);
    }
  }

  #[Test]
  public function s3CredentialsStayEncryptedInTheirRowsAndReloadAsPlaintext(): void {
    $this->saveS3Credentials();

    $this->assertCredentialRowsHoldCiphertextOfThePlaintext();
    $s3 = $this->reloadedS3Settings();
    self::assertSame(self::S3_KEY, $s3->getKey());
    self::assertSame(self::S3_SECRET, $s3->getSecret());
  }

  #[Test]
  public function savingTheSameS3PlaintextAgainKeepsTheRowsDecryptable(): void {
    $this->saveS3Credentials();
    $this->saveS3Credentials();

    $this->assertCredentialRowsHoldCiphertextOfThePlaintext();
    self::assertSame(self::S3_SECRET, $this->reloadedS3Settings()->getSecret());
  }

  #[Test]
  public function savingTheStorageCategoryReloadedFromRowsDoesNotEncryptItTwice(): void {
    $this->saveS3Credentials();

    /** @var array<string, mixed> $reloaded */
    $reloaded = $this->reloadSettings()->get('storage');
    $this->saveSettings('storage', $reloaded);

    $this->assertCredentialRowsHoldCiphertextOfThePlaintext();
    self::assertSame(self::S3_SECRET, $this->reloadedS3Settings()->getSecret());
  }

  #[Test]
  public function savingAnotherCategoryLeavesTheS3CredentialsDecryptable(): void {
    $this->saveS3Credentials();
    $this->saveSettings('media', ['maxSize' => '7M']);

    $this->assertCredentialRowsHoldCiphertextOfThePlaintext();
    self::assertSame(self::S3_SECRET, $this->reloadedS3Settings()->getSecret());
    self::assertSame('7M', $this->reloadSettings()->get('media.maxSize'));
  }

  #[Test]
  public function theFirstCategorySavedOnAnEmptyTableReloads(): void {
    self::assertSame(0, $this->settingsRowCount());

    $this->reloadSettings();
    $this->saveSettings('share', ['enableUrlShortening' => true, 'shortUrlLength' => 12]);

    self::assertSame(12, $this->reloadSettings()->get('share.shortUrlLength'));
  }

  #[Test]
  public function aNewKeySetTwiceBeforeTheFlushKeepsItsLastValue(): void {
    /** @var SettingsRepositoryInterface $repository */
    $repository = static::getContainer()->get(SettingsRepositoryInterface::class);

    $repository->set('media.maxSize', '7M', SettingCategory::Media);
    $repository->set('media.maxSize', '9M', SettingCategory::Media);
    $this->entityManager()->flush();

    self::assertSame('9M', $this->rawRow('media.maxSize'));
    self::assertSame(1, $this->settingsRowCount());
  }

  #[Test]
  public function aCategoryWithoutRowsStaysEmptyBesideASavedOne(): void {
    $this->saveSettings('share', ['enableUrlShortening' => true, 'shortUrlLength' => 12]);

    $settings = $this->reloadSettings();

    self::assertSame(12, $settings->get('share.shortUrlLength'));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Invalid Settings key');

    $settings->get('media.maxSize');
  }

  #[Test]
  public function staleRowsOfOneCategoryDoNotBlockLaterSavesAndARepairSaveSucceeds(): void {
    $this->seedRowsOfAnEarlierRelease();
    $this->seedRows(['storage.provider' => 's3'], SettingCategory::Storage);

    $this->saveSettings('share', ['enableUrlShortening' => true, 'shortUrlLength' => 12]);
    self::assertSame(12, $this->reloadSettings()->get('share.shortUrlLength'));

    $this->saveS3Credentials();
    self::assertSame(self::S3_KEY, $this->reloadedS3Settings()->getKey());
  }

  #[Test]
  public function demoRowsDoNotDisturbTheCategoriesAroundThem(): void {
    $this->seedRows(['media.maxSize' => '10M'], SettingCategory::from('media'));
    $this->seedRows(['demo.enabled' => true, 'demo.demoUsername' => 'demo'], SettingCategory::Demo);

    self::assertSame('10M', $this->reloadSettings()->get('media.maxSize'));

    $this->saveSettings('share', ['enableUrlShortening' => true, 'shortUrlLength' => 12]);

    self::assertSame(12, $this->reloadSettings()->get('share.shortUrlLength'));
    self::assertSame('10M', $this->reloadSettings()->get('media.maxSize'));
  }

  #[Test]
  public function rowsLeftByAnEarlierReleaseHydrateEveryCategoryAndTakeANewSave(): void {
    $this->seedRowsOfAnEarlierRelease();

    $this->saveSettings('share', ['enableUrlShortening' => true, 'shortUrlLength' => 12]);

    $settings = $this->reloadSettings();
    self::assertSame('local', $settings->get('storage.provider'));
    self::assertSame(6, $settings->get('user.password.minLength'));
    self::assertSame(71, $settings->get('image.compressionQuality'));
    self::assertTrue($settings->get('access.allowUnauthenticatedAccess'));
    self::assertSame('Earlier release', $settings->get('customization.siteName'));
    self::assertSame(12, $settings->get('share.shortUrlLength'));
  }

  #[Test]
  public function mediaFieldsSavedByAnAdminReloadFromTheApi(): void {
    $token = $this->bootAdmin();
    $media = [
      'maxSize' => '7M',
      'chunkSize' => '4M',
      'allowedFormats' => 'png,jpeg',
      'allowOnlyPublicMedia' => true,
      'enableDeduplication' => false,
      'enableLicensing' => true,
    ];

    $this->postSettings($token, 'media', $media);

    self::assertEquals([...$media, 'allowedVideoFormats' => 'all'], $this->globalSettings($token)['media'] ?? null);
  }

  /**
   * @return iterable<string, array{mixed, string}>
   */
  public static function formats(): iterable {
    yield 'everything' => ['all', 'all'];
    yield 'names' => ['webp,png', 'png,webp'];
    yield 'names written freely' => ['PNG, jpeg,', 'png,jpeg'];
    yield 'jpg for jpeg' => ['jpg', 'jpeg'];
    yield 'both spellings of jpeg' => ['jpg,jpeg', 'jpeg'];
    yield 'jpg in mixed case' => ['Jpg,PNG', 'png,jpeg'];
    yield 'an old number' => [3, 'png,jpeg'];
    yield 'an old number as text' => ['3', 'png,jpeg'];
    yield 'the old number for everything' => [-1, 'all'];
    yield 'the sum of every format' => [2047, 'png,jpeg,gif,webp,avif,svg,bmp,ico,tga,heic,tiff'];
  }

  #[Test]
  #[DataProvider('formats')]
  public function allowedFormatsAreStoredAndAnsweredByName(mixed $sent, string $stored): void {
    $token = $this->bootAdmin();

    $this->postSettings($token, 'media', ['maxSize' => '7M', 'allowedFormats' => $sent]);

    self::assertSame($stored, $this->rawRow('media.allowedFormats'));
    self::assertSame($stored, $this->globalSettings($token)['media']['allowedFormats'] ?? null);
  }

  #[Test]
  #[TestWith(['png,jpge', 'Unknown format "jpge"'])]
  #[TestWith(['', 'At least one allowed format is required'])]
  #[TestWith([0, 'At least one allowed format is required'])]
  public function allowedFormatsThatMakeNoSenseAreRefused(mixed $sent, string $message): void {
    $status = $this->sendJson('POST', '/api/settings', $this->bootAdmin(), [
      'category' => 'media',
      'settings' => ['maxSize' => '7M', 'allowedFormats' => $sent],
    ]);

    self::assertSame(400, $status);
    self::assertSame(
      ['property' => 'media.allowedFormats', 'message' => $message],
      $this->responsePayload()['error']['violations'][0] ?? null,
    );
  }

  #[Test]
  #[TestWith(['WebM, mp4,', 'mp4,webm'])]
  #[TestWith(['mkv, M4V', 'mp4,mkv'])]
  public function allowedVideoFormatsAreStoredAndAnsweredByNameBesideTheImageFormats(string $sent, string $stored): void {
    $token = $this->bootAdmin();

    $this->postSettings($token, 'media', ['maxSize' => '7M', 'allowedFormats' => 'png', 'allowedVideoFormats' => $sent]);

    self::assertSame($stored, $this->rawRow('media.allowedVideoFormats'));
    $media = $this->globalSettings($token)['media'] ?? null;
    self::assertIsArray($media);
    self::assertSame(['png', $stored], [$media['allowedFormats'] ?? null, $media['allowedVideoFormats'] ?? null]);
  }

  #[Test]
  public function aSaveWithoutTheVideoFormatsKeepsThem(): void {
    $token = $this->bootAdmin();
    $this->postSettings($token, 'media', ['maxSize' => '7M', 'allowedVideoFormats' => 'webm']);

    $this->postSettings($token, 'media', ['maxSize' => '8M']);

    $media = $this->globalSettings($token)['media'] ?? null;
    self::assertIsArray($media);
    self::assertSame(['8M', 'webm'], [$media['maxSize'] ?? null, $media['allowedVideoFormats'] ?? null]);
  }

  /**
   * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>, array<string, mixed>}>
   */
  public static function partialSaveProvider(): iterable {
    yield 'media' => [
      'media',
      ['maxSize' => '7M', 'chunkSize' => '4M', 'allowedFormats' => 'png', 'allowedVideoFormats' => 'webm', 'allowOnlyPublicMedia' => true, 'enableDeduplication' => false, 'enableLicensing' => false],
      ['enableLicensing' => true],
      ['enableLicensing' => true],
    ];

    yield 'user with part of the password policy' => [
      'user',
      ['allowRegistration' => false, 'approvalRequired' => false, 'localAuthEnabled' => true, 'password' => ['minLength' => 11, 'requirements' => 3], 'autoRedirectProviderId' => '0b8f3a52-6d41-4c1e-9a77-2f5d1c3e8a01'],
      ['password' => ['minLength' => 12]],
      ['password' => ['minLength' => 12, 'requirements' => 3]],
    ];

    yield 'user with the redirect cleared' => [
      'user',
      ['allowRegistration' => false, 'approvalRequired' => false, 'localAuthEnabled' => true, 'password' => ['minLength' => 11, 'requirements' => 3], 'autoRedirectProviderId' => '0b8f3a52-6d41-4c1e-9a77-2f5d1c3e8a01'],
      ['autoRedirectProviderId' => null],
      ['autoRedirectProviderId' => null],
    ];

    yield 'image with the target format cleared' => [
      'image',
      ['stripExifMetadata' => false, 'compressionQuality' => 66, 'targetFormat' => 'png', 'forceFormatConversion' => true, 'convertAnimatedImages' => true],
      ['targetFormat' => null],
      ['targetFormat' => null],
    ];

    yield 'access' => [
      'access',
      ['allowGuestUploads' => true, 'allowUnauthenticatedAccess' => true, 'requireSsl' => false, 'requireAuthForMediaShares' => true, 'requireAuthForCollectionShares' => true],
      ['allowGuestUploads' => false],
      ['allowGuestUploads' => false],
    ];

    yield 'share' => [
      'share',
      ['enableUrlShortening' => false, 'shortUrlLength' => 12],
      ['shortUrlLength' => 14],
      ['shortUrlLength' => 14],
    ];

    yield 'customization' => [
      'customization',
      ['siteName' => 'Kept', 'siteDescription' => 'Kept as well', 'logoUrl' => '/logo.png'],
      ['siteName' => 'Changed'],
      ['siteName' => 'Changed'],
    ];
  }

  /**
   * @param array<string, mixed> $saved
   * @param array<string, mixed> $sent
   * @param array<string, mixed> $changed
   */
  #[Test]
  #[DataProvider('partialSaveProvider')]
  public function aSaveKeepsWhatItLeavesOut(string $category, array $saved, array $sent, array $changed): void {
    $token = $this->bootAdmin();
    $this->postSettings($token, $category, $saved);

    $this->postSettings($token, $category, $sent);

    self::assertEquals([...$saved, ...$changed], $this->globalSettings($token)[$category] ?? null);
  }

  #[Test]
  public function theFirstSaveKeepsTheDefaultsItLeavesOut(): void {
    $token = $this->bootAdmin();
    $defaults = $this->globalSettings($token)['media'] ?? null;
    self::assertIsArray($defaults);

    $this->postSettings($token, 'media', ['enableLicensing' => true]);

    self::assertEquals([...$defaults, 'enableLicensing' => true], $this->globalSettings($token)['media'] ?? null);
  }

  #[Test]
  public function aStorageSaveKeepsTheCredentialsItLeavesOut(): void {
    $this->saveS3Credentials();

    $this->postSettings($this->bootAdmin(), 'storage', ['provider' => 's3', 'adapter' => ['s3' => ['bucket' => 'moved']]]);

    $this->assertCredentialRowsHoldCiphertextOfThePlaintext();
    self::assertSame('moved', $this->reloadedS3Settings()->getBucket());
    self::assertSame('us-east-1', $this->reloadedS3Settings()->getRegion());
  }

  #[Test]
  #[TestWith(['maxSize', '0M', 'Max size must be greater than 0'])]
  #[TestWith(['maxSize', '10241M', 'Max size cannot be greater than 10G'])]
  #[TestWith(['chunkSize', '0M', 'Chunk size cannot be smaller than 1M'])]
  #[TestWith(['chunkSize', '26M', 'Chunk size cannot be greater than 25M'])]
  public function sizesOutsideTheLimitsAreRefused(string $name, string $sent, string $message): void {
    $status = $this->sendJson('POST', '/api/settings', $this->bootAdmin(), [
      'category' => 'media',
      'settings' => ['maxSize' => '7M', $name => $sent],
    ]);

    self::assertSame(400, $status);
    self::assertSame(
      ['property' => 'media.' . $name, 'message' => $message],
      $this->responsePayload()['error']['violations'][0] ?? null,
    );
  }

  #[Test]
  public function theLargestMaxSizeIsAccepted(): void {
    $this->postSettings($this->bootAdmin(), 'media', ['maxSize' => '10240M']);

    self::assertSame('10240M', $this->rawRow('media.maxSize'));
  }

  #[Test]
  public function aStoredMaxSizeThatIsRefusedTodayStillLoadsAndCanBeRepaired(): void {
    $token = $this->bootAdmin();
    $this->seedRows(['media.maxSize' => '0M', 'media.allowedFormats' => 'png'], SettingCategory::Media);

    self::assertSame(200, $this->sendJson('GET', '/api/settings/public'));
    self::assertSame('0M', $this->globalSettings($token)['media']['maxSize'] ?? null);
    $this->postSettings($token, 'share', ['shortUrlLength' => 12]);

    $this->postSettings($token, 'media', ['maxSize' => '7M']);

    $media = $this->globalSettings($token)['media'] ?? null;
    self::assertIsArray($media);
    self::assertSame(['7M', 'png'], [$media['maxSize'] ?? null, $media['allowedFormats'] ?? null]);
  }

  #[Test]
  #[TestWith(['mp4,avi', 'Unknown format "avi"'])]
  #[TestWith(['png', 'Unknown format "png"'])]
  #[TestWith(['', 'At least one allowed format is required'])]
  public function allowedVideoFormatsThatMakeNoSenseAreRefused(string $sent, string $message): void {
    $status = $this->sendJson('POST', '/api/settings', $this->bootAdmin(), [
      'category' => 'media',
      'settings' => ['maxSize' => '7M', 'allowedVideoFormats' => $sent],
    ]);

    self::assertSame(400, $status);
    self::assertSame(
      ['property' => 'media.allowedVideoFormats', 'message' => $message],
      $this->responsePayload()['error']['violations'][0] ?? null,
    );
  }

  #[Test]
  public function movedFieldsSentUnderTheImageCategoryAreAcceptedAndNotApplied(): void {
    $token = $this->bootAdmin();
    $this->postSettings($token, 'media', ['maxSize' => '7M', 'chunkSize' => '4M']);
    $before = $this->globalSettings($token)['media'] ?? null;
    self::assertIsArray($before);

    $this->postSettings($token, 'image', [
      'compressionQuality' => 55,
      'maxSize' => '1M',
      'chunkSize' => '1M',
      'allowedFormats' => 'png',
      'allowOnlyPublicImages' => true,
      'allowOnlyPublicMedia' => true,
      'enableDeduplication' => false,
      'enableLicensing' => true,
    ]);

    $after = $this->globalSettings($token);

    self::assertSame($before, $after['media'] ?? null);
    self::assertSame(55, $after['image']['compressionQuality'] ?? null);
    self::assertArrayNotHasKey('maxSize', $after['image']);
  }

  /**
   * @return array<string, mixed>
   */
  private function globalSettings(string $token): array {
    self::assertSame(200, $this->apiRequest('GET', '/api/settings/global', $token));

    return $this->responsePayload();
  }

  /**
   * @param array<string, mixed> $settings
   */
  private function postSettings(string $token, string $category, array $settings): void {
    $status = $this->apiRequest(
      'POST',
      '/api/settings',
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['category' => $category, 'settings' => $settings], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], (string) $this->client->getResponse()->getContent());
  }

  private function saveS3Credentials(): void {
    $this->saveSettings('storage', [
      'provider' => 's3',
      'adapter' => [
        'local' => null,
        'smb' => null,
        's3' => [
          'region' => 'us-east-1',
          'bucket' => 'round-trip',
          'key' => self::S3_KEY,
          'secret' => self::S3_SECRET,
          'useCustomProvider' => false,
        ],
      ],
    ]);
  }

  private function assertCredentialRowsHoldCiphertextOfThePlaintext(): void {
    self::assertSame(self::S3_KEY, $this->decryptedRow('storage.adapter.s3.key'));
    self::assertSame(self::S3_SECRET, $this->decryptedRow('storage.adapter.s3.secret'));

    foreach ([self::S3_KEY => 'key', self::S3_SECRET => 'secret'] as $plaintext => $field) {
      $raw = $this->rawRow('storage.adapter.s3.' . $field);

      self::assertNotSame('', $raw);
      self::assertStringNotContainsString($plaintext, $raw);
    }
  }

  private function seedRowsOfAnEarlierRelease(): void {
    $this->seedRows([
      'storage.provider' => 'local',
      'storage.adapter.local.dir' => '/app/slink/images',
      'storage.adapter.s3.region' => '',
      'storage.adapter.s3.bucket' => '',
      'storage.adapter.s3.key' => '',
      'storage.adapter.s3.secret' => '',
    ], SettingCategory::Storage);
    $this->seedRows([
      'user.allowRegistration' => true,
      'user.approvalRequired' => false,
      'user.password.minLength' => 6,
      'user.password.requirements' => 0,
    ], SettingCategory::User);
    $this->seedRows([
      'image.maxSize' => '10M',
      'image.stripExifMetadata' => true,
      'image.compressionQuality' => 71,
      'image.allowOnlyPublicImages' => false,
      'image.enableDeduplication' => true,
    ], SettingCategory::Image);
    $this->seedRows([
      'access.allowGuestUploads' => false,
      'access.allowUnauthenticatedAccess' => true,
      'access.requireSsl' => false,
    ], SettingCategory::Access);
    $this->seedRows(['customization.siteName' => 'Earlier release'], SettingCategory::Customization);
  }

  /**
   * @param array<string, mixed> $rows
   */
  private function seedRows(array $rows, SettingCategory $category): void {
    /** @var SettingsRepositoryInterface $repository */
    $repository = static::getContainer()->get(SettingsRepositoryInterface::class);

    $repository->setBulk($rows, $category);
    $this->entityManager()->flush();
  }

  private function settingsRowCount(): int {
    return (int) $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM "settings"');
  }

  private function configurationProvider(): ConfigurationProviderInterface {
    /** @var ConfigurationProviderInterface $provider */
    $provider = static::getContainer()->get(ConfigurationProviderInterface::class);

    return $provider;
  }

  private function fallbackProvider(): ConfigurationProviderInterface {
    /** @var ConfigurationProviderLocator $locator */
    $locator = static::getContainer()->get(ConfigurationProviderLocator::class);

    return $locator->get(ConfigurationProvider::Default);
  }
}
