<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Settings;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Repository\SettingsRepositoryInterface;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20260416032039;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20260416155324;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20261031143201;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\VideoFixtures;

#[Group('sc-1227')]
final class MediaSettingsUpgradeTest extends HttpTestCase {
  use DrivesExplore;
  use ReloadsSettings;
  use RollsBackToPreviousRelease;
  use VideoFixtures;

  private const array MOVED = [
    'image.maxSize' => '1M',
    'image.chunkSize' => '1M',
    'image.allowedFormats' => 1,
    'image.allowOnlyPublicImages' => true,
    'image.enableDeduplication' => false,
    'image.enableLicensing' => true,
  ];

  private const array KEPT = [
    'image.stripExifMetadata' => false,
    'image.compressionQuality' => 66,
    'image.targetFormat' => 'png',
    'image.forceFormatConversion' => false,
    'image.convertAnimatedImages' => true,
  ];

  private const array RENAMED = [
    'image.maxSize' => 'media.maxSize',
    'image.chunkSize' => 'media.chunkSize',
    'image.allowedFormats' => 'media.allowedFormats',
    'image.allowOnlyPublicImages' => 'media.allowOnlyPublicMedia',
    'image.enableDeduplication' => 'media.enableDeduplication',
    'image.enableLicensing' => 'media.enableLicensing',
  ];

  private const array PREFERENCES = [
    'image.defaultVisibility' => 'public',
    'image.externalUploadAutoPublish' => true,
    'image.stripExifMetadataOverride' => 'strip',
    'display.theme' => 'nord',
  ];

  private string $ownerId = '';
  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerId = $this->createUser('media-owner@local.test', 'mediaowner', self::PASSWORD);
    $this->ownerToken = $this->login('mediaowner', self::PASSWORD);
    self::assertContains(
      $this->sendJson('PATCH', '/api/user/preferences', $this->ownerToken, ['display.theme' => 'nord']),
      [200, 204],
    );

    $this->rollBackToPreviousRelease();
  }

  #[Test]
  public function movedRowsBecomeMediaRowsAndImageOnlyRowsStay(): void {
    $this->seedLegacySettings();
    $before = $this->rows();

    $this->upgrade();

    $after = $this->rows();

    foreach (self::RENAMED as $old => $new) {
      self::assertArrayNotHasKey($old, $after);
      self::assertSame('media', $after[$new]['category'] ?? null, $new);
    }

    foreach (\array_keys(self::KEPT) as $key) {
      self::assertSame($before[$key], $after[$key] ?? null, $key);
    }

    $settings = $this->reloadSettings();

    foreach (self::RENAMED as $old => $new) {
      self::assertSame([...self::MOVED, 'image.allowedFormats' => 'png'][$old], $settings->get($new), $new);
    }
  }

  #[Test]
  public function anExistingMediaRowWinsAndTheImageRowIsRemoved(): void {
    $this->seedLegacySettings();
    $this->connection()->insert('settings', [
      '"key"' => 'media.maxSize',
      'value' => '9M',
      'type' => 'string',
      'category' => 'media',
    ]);

    $this->upgrade();

    self::assertArrayNotHasKey('image.maxSize', $this->rows());
    $settings = $this->reloadSettings();
    self::assertSame('9M', $settings->get('media.maxSize'));
    self::assertSame('1M', $settings->get('media.chunkSize'));
  }

  #[Test]
  #[TestWith(['image.allowedFormats', 3, 'png,jpeg'])]
  #[TestWith(['image.allowedFormats', 2047, 'png,jpeg,gif,webp,avif,svg,bmp,ico,tga,heic,tiff'])]
  #[TestWith(['image.allowedFormats', -1, 'all'])]
  #[TestWith(['media.allowedFormats', 9, 'png,webp'])]
  #[TestWith(['media.allowedFormats', 'webp,png', 'webp,png'])]
  #[TestWith(['media.allowedFormats', 'all', 'all'])]
  public function theStoredFormatsBecomeNames(string $key, int|string $stored, string $expected): void {
    $settings = static::getContainer()->get(SettingsRepositoryInterface::class);
    self::assertInstanceOf(SettingsRepositoryInterface::class, $settings);
    $settings->set($key, $stored, SettingCategory::Image);
    $this->entityManager()->flush();

    $this->upgrade();

    $row = $this->rows()['media.allowedFormats'] ?? null;
    self::assertIsArray($row);
    self::assertSame([$expected, 'string'], [$row['value'], $row['type']]);
  }

  #[Test]
  public function anInstallWithoutStoredFormatsGetsNone(): void {
    $this->upgrade();

    self::assertArrayNotHasKey('media.allowedFormats', $this->rows());
  }

  #[Test]
  public function storedPreferencesMoveToTheMediaKeys(): void {
    $this->seedLegacyPreferences();

    $this->upgrade();

    self::assertEquals([
      'media.defaultVisibility' => 'public',
      'media.externalUploadAutoPublish' => true,
      'image.stripExifMetadataOverride' => 'strip',
      'display.theme' => 'nord',
    ], $this->storedPreferences());
  }

  #[Test]
  public function aSecondApplicationChangesNothing(): void {
    $this->seedLegacySettings();
    $this->seedLegacyPreferences();
    $pending = $this->pendingMigrations();

    $this->upgrade();

    $added = \array_values(\array_diff($pending, [
      Migration20260416032039::class,
      Migration20260416155324::class,
      Migration20261031143201::class,
    ]));
    self::assertNotSame([], $added, 'No new data migration rewrites the legacy rows.');
    $once = [$this->rows(), $this->storedPreferences()];

    foreach ($added as $migration) {
      $this->connection()->executeStatement('DELETE FROM data_migration_versions WHERE version = ?', [$migration]);
    }

    self::assertSame($added, \array_values(\array_intersect($this->pendingMigrations(), $added)));

    $this->upgrade();

    self::assertSame($once, [$this->rows(), $this->storedPreferences()]);
  }

  #[Test]
  public function theUpgradedInstallEnforcesTheRulesItHadBefore(): void {
    $this->seedLegacySettings();

    $this->upgrade();

    self::assertSame(200, $this->sendJson('GET', '/api/settings/public'));
    $public = $this->responsePayload();
    $data = $public['data'] ?? $public;
    self::assertIsArray($data);
    $media = $data['media'] ?? null;
    self::assertIsArray($media);
    self::assertSame('1M', $media['maxSize'] ?? null);
    self::assertSame('1M', $media['chunkSize'] ?? null);
    self::assertSame(['PNG', 'MP4', 'WebM', 'MOV', 'MKV'], $media['allowedFormatLabels'] ?? null);
    self::assertTrue($media['allowOnlyPublicMedia'] ?? null);
    self::assertTrue($media['enableLicensing'] ?? null);

    self::assertSame(422, $this->uploadStatus($this->gif()));
    self::assertContains($this->uploadStatus($this->pngOfAtLeast(1536 * 1024)), [413, 422]);

    $bytes = (string) \file_get_contents($this->sampleImage()->getPathname());
    $first = $this->acceptedUpload($this->pngFrom($bytes));
    $second = $this->acceptedUpload($this->pngFrom($bytes));

    self::assertNotSame($first, $second);
    self::assertEqualsCanonicalizing([$first, $second], $this->explored());
  }

  #[Test]
  public function aUserFromBeforeTheUpgradeKeepsTheirUploadChoices(): void {
    $this->seedLegacyPreferences();

    $this->upgrade();

    self::assertSame(200, $this->apiRequest('GET', '/api/user/preferences', $this->ownerToken));
    $preferences = $this->responsePayload()['data'] ?? null;
    self::assertIsArray($preferences);
    self::assertSame('public', $preferences['media.defaultVisibility'] ?? null);
    self::assertTrue($preferences['media.externalUploadAutoPublish'] ?? null);

    $uploaded = $this->acceptedUpload($this->sampleImage());

    self::assertContains($uploaded, $this->explored());
  }

  #[Test]
  #[Group('sc-1022')]
  public function limitedImageFormatsStayAndEveryVideoFormatIsAccepted(): void {
    $settings = static::getContainer()->get(SettingsRepositoryInterface::class);
    self::assertInstanceOf(SettingsRepositoryInterface::class, $settings);
    $settings->set('media.allowedFormats', 'png,jpeg', SettingCategory::Image);
    $this->entityManager()->flush();

    $this->upgrade();

    self::assertSame('png,jpeg', $this->rows()['media.allowedFormats']['value'] ?? null);
    self::assertSame(422, $this->uploadStatus($this->gif()));
    $this->acceptedUpload($this->sampleImage());
    $this->acceptedUpload($this->uploadedVideo('clip.mp4', 'video/mp4'));
    $this->acceptedUpload($this->uploadedVideo('clip.webm', 'video/webm'));
    $this->acceptedUpload($this->uploadedVideo('clip.mov', 'video/quicktime'));
    $this->acceptedUpload($this->uploadedVideo('clip.mkv', 'video/x-matroska'));
  }

  private function upgrade(): void {
    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    $this->entityManager()->clear();
  }

  private function seedLegacySettings(): void {
    $settings = static::getContainer()->get(SettingsRepositoryInterface::class);
    self::assertInstanceOf(SettingsRepositoryInterface::class, $settings);
    $settings->setBulk([...self::MOVED, ...self::KEPT], SettingCategory::Image);
    $this->entityManager()->flush();
  }

  private function seedLegacyPreferences(): void {
    self::assertSame(1, $this->connection()->executeStatement(
      'UPDATE user_preferences SET preferences = ? WHERE user_id = ?',
      [\json_encode(self::PREFERENCES, JSON_THROW_ON_ERROR), $this->ownerId],
    ));
    $this->entityManager()->clear();
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function rows(): array {
    return $this->connection()->fetchAllAssociativeIndexed(
      'SELECT "key", value, type, category FROM settings ORDER BY "key"',
    );
  }

  /**
   * @return array<string, mixed>
   */
  private function storedPreferences(): array {
    $stored = $this->connection()->fetchOne(
      'SELECT preferences FROM user_preferences WHERE user_id = ?',
      [$this->ownerId],
    );
    self::assertIsString($stored);

    /** @var array<string, mixed> $preferences */
    $preferences = \json_decode($stored, true, 512, JSON_THROW_ON_ERROR);

    return $preferences;
  }

  /**
   * @return list<string>
   */
  private function pendingMigrations(): array {
    $runner = static::getContainer()->get(DataMigrationRunner::class);
    self::assertInstanceOf(DataMigrationRunner::class, $runner);
    $runner->ensureTable();

    return \array_values(\array_map(static fn (object $migration): string => $migration::class, $runner->getPending()));
  }

  private function uploadStatus(UploadedFile $file): int {
    $this->client->request(
      'POST',
      '/api/media',
      [],
      ['image' => $file],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );

    return $this->client->getResponse()->getStatusCode();
  }

  private function acceptedUpload(UploadedFile $file): string {
    self::assertContains($this->uploadStatus($file), [200, 201], (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function pngFrom(string $bytes): UploadedFile {
    $path = \tempnam(\sys_get_temp_dir(), 'slink_media_') . '.png';
    \file_put_contents($path, $bytes);

    return new UploadedFile($path, 'sample.png', 'image/png', null, true);
  }

  private function pngOfAtLeast(int $size): UploadedFile {
    $png = (string) \file_get_contents($this->sampleImage()->getPathname());
    $text = "Comment\x00" . \str_repeat('A', $size);
    $chunk = \pack('N', \strlen($text)) . 'tEXt' . $text . \pack('N', \crc32('tEXt' . $text));

    return $this->pngFrom(\substr($png, 0, -12) . $chunk . \substr($png, -12));
  }

  private function gif(): UploadedFile {
    $path = \tempnam(\sys_get_temp_dir(), 'slink_media_') . '.gif';
    \file_put_contents($path, \base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true));

    return new UploadedFile($path, 'sample.gif', 'image/gif', null, true);
  }
}
