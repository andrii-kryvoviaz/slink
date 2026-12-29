<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1227')]
final class UpdateUserPreferencesTest extends HttpTestCase {
  private const array SEED = [
    'license.default' => 'cc-by',
    'navigation.landingPage' => 'upload',
    'media.defaultVisibility' => 'public',
    'image.stripExifMetadataOverride' => 'strip',
    'media.externalUploadAutoPublish' => true,
    'display.language' => 'de',
    'display.theme' => 'nord',
  ];

  private string $ownerToken = '';
  private string $ownerId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerId = $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
  }

  /**
   * @param array<string, mixed> $body
   */
  private function patch(array $body): void {
    $status = $this->apiRequest(
      'PATCH',
      '/api/user/preferences',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );

    self::assertContains(
      $status,
      [200, 204],
      'Update preferences failed: ' . (string) $this->client->getResponse()->getContent(),
    );
  }

  /**
   * @return array<string, mixed>
   */
  private function read(string $path): array {
    $status = $this->apiRequest('GET', $path, $this->ownerToken);
    self::assertSame(200, $status, 'Read failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array<string, mixed> $data */
    $data = $this->responsePayload()['data'] ?? [];

    return $data;
  }

  /**
   * @return array<string, mixed>
   */
  private function readMedia(string $imageId): array {
    $status = $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $this->ownerToken);
    self::assertSame(200, $status, 'Read failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->responsePayload();
  }

  private function license(string $imageId, ?string $token = null): ?string {
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $token ?? $this->ownerToken));

    return $this->responsePayload()['media']['license']['id'] ?? null;
  }

  /**
   * @return list<string>
   */
  private function uploadOwnerImages(): array {
    $settings = ['maxSize' => '5M', 'enableDeduplication' => false];

    $this->saveSettings('media', [...$settings, 'enableLicensing' => false]);
    $unlicensed = $this->uploadImage($this->ownerToken, false);

    $this->saveSettings('media', [...$settings, 'enableLicensing' => true]);

    return [
      $unlicensed,
      $this->uploadImage($this->ownerToken, false),
      $this->uploadImage($this->ownerToken, false),
    ];
  }

  private function changeLicense(string $imageId, string $license): void {
    self::assertContains($this->apiRequest(
      'PATCH',
      '/api/media/' . $imageId,
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['license' => $license], JSON_THROW_ON_ERROR),
    ), [200, 204]);
  }

  private function entityManager(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get('doctrine.orm.read_model_entity_manager');

    return $entityManager;
  }

  /**
   * @return array<string, string>
   */
  private function licenseRows(): array {
    /** @var array<string, string> $rows */
    $rows = $this->entityManager()->getConnection()->fetchAllKeyValue(
      'SELECT uuid, license FROM media ORDER BY uuid',
    );

    return $rows;
  }

  #[Test]
  public function everyStoredPreferenceRoundTrips(): void {
    $this->patch(self::SEED);

    $preferences = $this->read('/api/user/preferences');

    foreach (self::SEED as $key => $value) {
      self::assertSame($value, $preferences[$key] ?? null, $key);
    }
  }

  #[Test]
  public function aSingleKeyPatchLeavesTheOtherKeysUnchanged(): void {
    $this->patch(self::SEED);
    $this->patch(['display.theme' => 'catppuccin']);

    $preferences = $this->read('/api/user/preferences');

    self::assertSame('catppuccin', $preferences['display.theme'] ?? null);

    foreach (self::SEED as $key => $value) {
      if ($key === 'display.theme') {
        continue;
      }

      self::assertSame($value, $preferences[$key] ?? null, $key);
    }
  }

  #[Test]
  public function aNullLicenseLeavesTheStoredLicenseUnchanged(): void {
    $this->patch(['license.default' => 'cc-by']);
    $this->patch(['license.default' => null]);

    $preferences = $this->read('/api/user/preferences');

    self::assertSame('cc-by', $preferences['license.default'] ?? null);
  }

  #[Test]
  public function aStringBooleanIsStoredAsABoolean(): void {
    $this->patch(['media.externalUploadAutoPublish' => 'true']);

    $preferences = $this->read('/api/user/preferences');
    self::assertSame(true, $preferences['media.externalUploadAutoPublish'] ?? null);

    $this->patch(['media.externalUploadAutoPublish' => 'false']);

    $preferences = $this->read('/api/user/preferences');
    self::assertSame(false, $preferences['media.externalUploadAutoPublish'] ?? null);
  }

  #[Test]
  public function aStringFalseSyncTriggerSkipsTheSync(): void {
    $this->saveSettings('media', ['maxSize' => '5M', 'enableLicensing' => true]);
    $imageId = $this->uploadImage($this->ownerToken, false);

    $this->patch(['license.default' => 'cc-by', 'license.syncToMedia' => 'false']);

    $detail = $this->readMedia($imageId);
    self::assertNotSame('cc-by', $detail['media']['license']['id'] ?? null);
  }

  #[Test]
  #[TestWith(['display.theme', 'nord', 'solarized'])]
  #[TestWith(['license.default', 'cc-by', 'none'])]
  public function anInvalidValueIsRejectedAndNothingChanges(string $key, string $stored, string $invalid): void {
    $this->patch([$key => $stored]);

    self::assertSame(422, $this->apiRequest(
      'PATCH',
      '/api/user/preferences',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode([$key => $invalid], JSON_THROW_ON_ERROR),
    ));

    $preferences = $this->read('/api/user/preferences');
    self::assertSame($stored, $preferences[$key] ?? null);
  }

  #[Test]
  #[TestWith([true])]
  #[TestWith(['true'])]
  public function theSyncTriggerLicensesExistingImagesAndIsNotStored(bool|string $syncToMedia): void {
    $this->saveSettings('media', ['maxSize' => '5M', 'enableLicensing' => true]);
    $imageId = $this->uploadImage($this->ownerToken, false);

    $before = $this->readMedia($imageId);
    self::assertNotSame('cc-by', $before['media']['license']['id'] ?? null);

    $this->patch(['license.default' => 'cc-by', 'license.syncToMedia' => $syncToMedia]);

    $detail = $this->readMedia($imageId);
    self::assertSame('cc-by', $detail['media']['license']['id'] ?? null);

    $preferences = $this->read('/api/user/preferences');
    self::assertArrayNotHasKey('license.syncToMedia', $preferences);
    self::assertSame('cc-by', $preferences['license.default'] ?? null);
  }

  #[Test]
  public function theSyncLicensesEveryImageOfTheUserInOneUpdate(): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    $imageIds = $this->uploadOwnerImages();
    $memberImageId = $this->uploadImage($memberToken, false);
    $memberLicense = $this->license($memberImageId, $memberToken);

    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $holder->reset();

    $this->patch(['license.default' => 'cc-by', 'license.syncToMedia' => true]);

    /** @var list<array{sql: string}> $executed */
    $executed = $holder->getData()['read_model'] ?? [];
    $updates = \preg_grep('/^UPDATE "?media/', \array_column($executed, 'sql'));

    foreach ($imageIds as $imageId) {
      self::assertSame('cc-by', $this->license($imageId));
    }

    self::assertNotSame('cc-by', $memberLicense);
    self::assertSame($memberLicense, $this->license($memberImageId, $memberToken));
    self::assertCount(1, $updates ?: []);
  }

  #[Test]
  public function anImageLicenseCanBeChangedAfterASync(): void {
    $imageIds = $this->uploadOwnerImages();
    $this->patch(['license.default' => 'cc-by', 'license.syncToMedia' => true]);

    foreach ($imageIds as $changed => $changedId) {
      self::assertContains($this->apiRequest(
        'PATCH',
        '/api/media/' . $changedId,
        $this->ownerToken,
        ['CONTENT_TYPE' => 'application/json'],
        \json_encode(['license' => 'cc0'], JSON_THROW_ON_ERROR),
      ), [200, 204]);

      foreach ($imageIds as $position => $imageId) {
        self::assertSame($position <= $changed ? 'cc0' : 'cc-by', $this->license($imageId));
      }
    }
  }

  #[Test]
  public function laterLicenseChangesLeaveTheOtherSyncedLicensesAlone(): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    $imageIds = $this->uploadOwnerImages();
    $memberImageId = $this->uploadImage($memberToken, false);
    $memberLicense = $this->license($memberImageId, $memberToken);

    $this->patch(['license.default' => 'cc-by', 'license.syncToMedia' => true]);
    $this->changeLicense($imageIds[1], 'cc0');
    $this->patch(['license.default' => 'cc-by-nc']);
    $imageIds[] = $this->uploadImage($this->ownerToken, false);

    self::assertSame(['cc-by', 'cc0', 'cc-by', 'cc-by-nc'], \array_map($this->license(...), $imageIds));
    self::assertSame($memberLicense, $this->license($memberImageId, $memberToken));
  }

  #[Test]
  #[TestWith([true, true, true])]
  #[TestWith([true, false, false])]
  #[TestWith([false, true, false])]
  public function licensesChangeOnlyWhenTheSyncIsRequestedAndLicensingIsOn(bool $licensing, bool $syncToImages, bool $synced): void {
    $imageIds = $this->uploadOwnerImages();
    $this->saveSettings('media', ['maxSize' => '5M', 'enableLicensing' => $licensing]);
    $rows = $this->licenseRows();
    self::assertNotContains('cc-by', $rows);

    $this->patch(['license.default' => 'cc-by', 'license.syncToMedia' => $syncToImages]);

    if ($synced) {
      $rows = \array_fill_keys($imageIds, 'cc-by');
      \ksort($rows);
    }

    self::assertSame($rows, $this->licenseRows());
  }

  #[Test]
  public function aFailedSyncLeavesTheLicensesUnchanged(): void {
    [$refused] = $this->uploadOwnerImages();
    $rows = $this->licenseRows();
    self::assertCount(3, $rows);

    $connection = $this->entityManager()->getConnection();
    $connection->executeStatement(\sprintf(
      "CREATE TRIGGER refuse_license BEFORE UPDATE OF license ON media WHEN NEW.uuid = '%s' BEGIN SELECT RAISE(ABORT, 'refused'); END",
      $refused,
    ));

    try {
      self::assertSame(500, $this->apiRequest(
        'PATCH',
        '/api/user/preferences',
        $this->ownerToken,
        ['CONTENT_TYPE' => 'application/json'],
        \json_encode(['license.default' => 'cc-by', 'license.syncToMedia' => true], JSON_THROW_ON_ERROR),
      ));
    } finally {
      $connection->executeStatement('DROP TRIGGER refuse_license');
    }

    self::assertSame($rows, $this->licenseRows());
  }

  #[Test]
  public function theOldRequestKeysSucceedAndChangeNothing(): void {
    $this->saveSettings('media', ['maxSize' => '5M', 'enableLicensing' => true]);
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->patch([
      'license.default' => 'cc-by',
      'media.defaultVisibility' => 'private',
      'media.externalUploadAutoPublish' => false,
    ]);
    $before = $this->read('/api/user/preferences');

    $this->patch([
      'image.defaultVisibility' => 'public',
      'image.externalUploadAutoPublish' => true,
      'license.syncToImages' => true,
    ]);

    $after = $this->read('/api/user/preferences');
    self::assertSame('private', $after['media.defaultVisibility'] ?? null);
    self::assertFalse($after['media.externalUploadAutoPublish'] ?? null);
    self::assertSame($before, $after);
    self::assertNotSame('cc-by', $this->readMedia($imageId)['media']['license']['id'] ?? null);
  }

  #[Test]
  public function preferencesStoredUnderTheOldKeysKeepTheirValuesThroughAWrite(): void {
    $this->patch(['display.theme' => 'nord']);
    $this->storeRawPreferences([
      'image.defaultVisibility' => 'public',
      'image.externalUploadAutoPublish' => true,
      'display.theme' => 'nord',
    ]);

    $read = $this->read('/api/user/preferences');
    self::assertSame('public', $read['media.defaultVisibility'] ?? null);
    self::assertTrue($read['media.externalUploadAutoPublish'] ?? null);

    $this->patch(['display.theme' => 'catppuccin']);

    $written = $this->read('/api/user/preferences');
    self::assertSame('public', $written['media.defaultVisibility'] ?? null);
    self::assertTrue($written['media.externalUploadAutoPublish'] ?? null);
  }

  /**
   * @param array<string, mixed> $preferences
   */
  private function storeRawPreferences(array $preferences): void {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

    self::assertSame(1, $entityManager->getConnection()->executeStatement(
      'UPDATE user_preferences SET preferences = ? WHERE user_id = ?',
      [\json_encode($preferences, JSON_THROW_ON_ERROR), $this->ownerId],
    ));
    $entityManager->clear();
  }
}
