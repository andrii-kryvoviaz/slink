<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use EventSauce\EventSourcing\Message;
use EventSauce\EventSourcing\Serialization\MessageSerializer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Image\Domain\Event\ImageLicenseWasUpdated;
use Slink\Image\Domain\Event\ImageWasCreated;
use Slink\Image\Infrastructure\ReadModel\Projection\ImageProjection;
use Slink\Image\Infrastructure\ReadModel\View\ImageLicenseView;
use Slink\User\Domain\Event\UserLicenseWasSynced;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\HttpTestCase;

final class UpdateUserPreferencesTest extends HttpTestCase {
  private const array SEED = [
    'license.default' => 'cc-by',
    'navigation.landingPage' => 'upload',
    'image.defaultVisibility' => 'public',
    'image.stripExifMetadataOverride' => 'strip',
    'image.externalUploadAutoPublish' => true,
    'display.language' => 'de',
    'display.theme' => 'nord',
  ];

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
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

  private function license(string $imageId, ?string $token = null): ?string {
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/image/%s/detail', $imageId), $token ?? $this->ownerToken));

    /** @var array{data?: array{license?: ?string}} $payload */
    $payload = $this->responsePayload();

    return $payload['data']['license'] ?? null;
  }

  /**
   * @return list<string>
   */
  private function uploadOwnerImages(): array {
    $settings = ['maxSize' => '5M', 'enableDeduplication' => false];

    $this->saveSettings('image', [...$settings, 'enableLicensing' => false]);
    $unlicensed = $this->uploadImage($this->ownerToken, false);

    $this->saveSettings('image', [...$settings, 'enableLicensing' => true]);

    return [
      $unlicensed,
      $this->uploadImage($this->ownerToken, false),
      $this->uploadImage($this->ownerToken, false),
    ];
  }

  private function changeLicense(string $imageId, string $license): void {
    self::assertContains($this->apiRequest(
      'PATCH',
      '/api/image/' . $imageId,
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

  private function eventStore(): Connection {
    /** @var Connection $connection */
    $connection = static::getContainer()->get('doctrine.dbal.event_store_connection');

    return $connection;
  }

  /**
   * @return array<string, string>
   */
  private function licenseRows(): array {
    /** @var array<string, string> $rows */
    $rows = $this->entityManager()->getConnection()->fetchAllKeyValue(
      'SELECT image_id, license FROM image_license ORDER BY image_id',
    );

    return $rows;
  }

  private function beforeLicenseIsAdded(\Closure $callback): void {
    $this->entityManager()->getEventManager()->addEventListener(Events::prePersist, new readonly class($callback) {
      public function __construct(private \Closure $callback) {}

      /**
       * @param LifecycleEventArgs<EntityManagerInterface> $args
       */
      public function prePersist(LifecycleEventArgs $args): void {
        $license = $args->getObject();

        if ($license instanceof ImageLicenseView) {
          ($this->callback)($license->getImage()->getUuid());
        }
      }
    });
  }

  private function replayLicenses(): void {
    /** @var MessageSerializer $serializer */
    $serializer = static::getContainer()->get('event_sauce.message_serializer');
    /** @var ImageProjection $projection */
    $projection = static::getContainer()->get(ImageProjection::class);
    /** @var list<string> $payloads */
    $payloads = $this->eventStore()->fetchFirstColumn('SELECT payload FROM event_store ORDER BY rowid');

    $entityManager = $this->entityManager();
    $entityManager->getConnection()->executeStatement('DELETE FROM image_license');

    foreach ($payloads as $payload) {
      /** @var array<string, mixed> $stored */
      $stored = \json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
      $event = $serializer->unserializePayload($stored)->payload();

      if ($event instanceof ImageWasCreated) {
        $event = new ImageLicenseWasUpdated($event->id, $event->license);
      }

      if (!$event instanceof ImageLicenseWasUpdated && !$event instanceof UserLicenseWasSynced) {
        continue;
      }

      $entityManager->clear();
      $projection->handle(new Message($event));
      $entityManager->flush();
    }

    $entityManager->clear();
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
    $this->patch(['image.externalUploadAutoPublish' => 'true']);

    $preferences = $this->read('/api/user/preferences');
    self::assertSame(true, $preferences['image.externalUploadAutoPublish'] ?? null);

    $this->patch(['image.externalUploadAutoPublish' => 'false']);

    $preferences = $this->read('/api/user/preferences');
    self::assertSame(false, $preferences['image.externalUploadAutoPublish'] ?? null);
  }

  #[Test]
  public function aStringFalseSyncTriggerSkipsTheSync(): void {
    $this->saveSettings('image', ['maxSize' => '5M', 'enableLicensing' => true]);
    $imageId = $this->uploadImage($this->ownerToken, false);

    $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => 'false']);

    $detail = $this->read(\sprintf('/api/image/%s/detail', $imageId));
    self::assertNotSame('cc-by', $detail['license'] ?? null);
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
  public function theSyncTriggerLicensesExistingImagesAndIsNotStored(bool|string $syncToImages): void {
    $this->saveSettings('image', ['maxSize' => '5M', 'enableLicensing' => true]);
    $imageId = $this->uploadImage($this->ownerToken, false);

    $before = $this->read(\sprintf('/api/image/%s/detail', $imageId));
    self::assertNotSame('cc-by', $before['license'] ?? null);

    $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => $syncToImages]);

    $detail = $this->read(\sprintf('/api/image/%s/detail', $imageId));
    self::assertSame('cc-by', $detail['license'] ?? null);

    $preferences = $this->read('/api/user/preferences');
    self::assertArrayNotHasKey('license.syncToImages', $preferences);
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

    $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => true]);

    /** @var list<array{sql: string}> $executed */
    $executed = $holder->getData()['read_model'] ?? [];
    $updates = \preg_grep('/^UPDATE "?image_license/', \array_column($executed, 'sql'));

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
    $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => true]);

    foreach ($imageIds as $changed => $changedId) {
      self::assertContains($this->apiRequest(
        'PATCH',
        '/api/image/' . $changedId,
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
  public function replayedEventsRestoreEveryLicense(): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    $imageIds = $this->uploadOwnerImages();
    $memberImageId = $this->uploadImage($memberToken, false);

    $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => true]);
    $this->changeLicense($imageIds[1], 'cc0');
    $this->patch(['license.default' => 'cc-by-nc']);
    $imageIds[] = $this->uploadImage($this->ownerToken, false);

    $licenses = \array_map($this->license(...), $imageIds);
    $memberLicense = $this->license($memberImageId, $memberToken);
    $rows = $this->licenseRows();
    self::assertSame(['cc-by', 'cc0', 'cc-by', 'cc-by-nc'], $licenses);

    $this->replayLicenses();

    self::assertSame($licenses, \array_map($this->license(...), $imageIds));
    self::assertSame($memberLicense, $this->license($memberImageId, $memberToken));
    self::assertSame($rows, $this->licenseRows());
  }

  /**
   * @param list<string> $recorded
   */
  #[Test]
  #[TestWith([true, true, ['user_preferences_was_updated', 'user_license_was_synced']])]
  #[TestWith([true, false, ['user_preferences_was_updated']])]
  #[TestWith([false, true, ['user_preferences_was_updated']])]
  public function aSyncIsRecordedOnceForTheUser(bool $licensing, bool $syncToImages, array $recorded): void {
    $this->uploadOwnerImages();
    $this->saveSettings('image', ['maxSize' => '5M', 'enableLicensing' => $licensing]);
    $last = $this->eventStore()->fetchOne('SELECT MAX(rowid) FROM event_store');

    $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => $syncToImages]);

    /** @var list<string> $types */
    $types = $this->eventStore()->fetchFirstColumn(
      "SELECT json_extract(payload, '$.headers.__event_type') FROM event_store WHERE rowid > ? ORDER BY rowid",
      [$last],
    );
    self::assertSame(\array_map(static fn (string $event): string => 'slink.user.domain.event.' . $event, $recorded), $types);
  }

  #[Test]
  public function aFailedSyncLeavesTheLicensesUnchanged(): void {
    $this->uploadOwnerImages();
    $rows = $this->licenseRows();
    self::assertCount(2, $rows);

    $failure = new \RuntimeException('The license row was refused');
    $this->beforeLicenseIsAdded(static fn () => throw $failure);
    $this->client->catchExceptions(false);

    try {
      $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => true]);
      self::fail('The failure did not reach the caller');
    } catch (\RuntimeException $exception) {
      self::assertSame($failure, $exception);
    }

    self::assertSame($rows, $this->licenseRows());
  }

  #[Test]
  public function noOtherConnectionAddsALicenseDuringASync(): void {
    [$unlicensed] = $this->uploadOwnerImages();

    /** @var array{path: string} $params */
    $params = $this->entityManager()->getConnection()->getParams();
    $rival = new \PDO('sqlite:' . $params['path'], options: [\PDO::ATTR_TIMEOUT => 0]);
    /** @var \ArrayObject<string, string> $attempts */
    $attempts = new \ArrayObject();

    $this->beforeLicenseIsAdded(static function (string $imageId) use ($rival, $attempts): void {
      try {
        $rival->prepare("INSERT INTO image_license (uuid, image_id, license) VALUES ('rival', ?, 'cc0')")->execute([$imageId]);
        $attempts[$imageId] = 'added';
      } catch (\PDOException $exception) {
        $attempts[$imageId] = $exception->getMessage();
      }
    });

    $this->patch(['license.default' => 'cc-by', 'license.syncToImages' => true]);

    self::assertSame([$unlicensed], \array_keys($attempts->getArrayCopy()));
    self::assertStringContainsString('database is locked', (string) $attempts[$unlicensed]);
    self::assertSame('cc-by', $this->license($unlicensed));
  }
}
