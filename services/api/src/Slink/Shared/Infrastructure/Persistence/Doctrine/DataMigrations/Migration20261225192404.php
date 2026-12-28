<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations;

use Doctrine\DBAL\Connection;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Enum\SettingType;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;

final class Migration20261225192404 implements DataMigrationInterface {
  private const array RENAMED = [
    'image.maxSize' => 'media.maxSize',
    'image.chunkSize' => 'media.chunkSize',
    'image.allowedFormats' => 'media.allowedFormats',
    'image.allowOnlyPublicImages' => 'media.allowOnlyPublicMedia',
    'image.enableDeduplication' => 'media.enableDeduplication',
    'image.enableLicensing' => 'media.enableLicensing',
  ];

  private const array PREFERENCES = [
    'image.defaultVisibility' => 'media.defaultVisibility',
    'image.externalUploadAutoPublish' => 'media.externalUploadAutoPublish',
  ];

  private const array FORMATS = ['png', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico', 'tga', 'heic', 'tiff'];

  public function __construct(
    private readonly Connection $connection,
  ) {}

  public function up(): void {
    $this->moveSettings();
    $this->nameFormats();
    $this->movePreferences();
  }

  public function down(): void {}

  public function getDescription(): string {
    return 'Move the upload settings from the image category to media and rename the stored preference keys, and store the allowed formats by name';
  }

  private function moveSettings(): void {
    $category = SettingCategory::Media->getCategoryKey();

    foreach (self::RENAMED as $old => $new) {
      $this->connection->executeStatement(
        'DELETE FROM settings WHERE "key" = :old AND EXISTS (SELECT 1 FROM settings WHERE "key" = :new)',
        ['old' => $old, 'new' => $new],
      );
      $this->connection->executeStatement(
        'UPDATE settings SET "key" = :new, category = :category WHERE "key" = :old',
        ['old' => $old, 'new' => $new, 'category' => $category],
      );
    }
  }

  private function nameFormats(): void {
    $number = $this->connection->fetchOne(
      'SELECT value FROM settings WHERE "key" = :key AND type = :type',
      ['key' => 'media.allowedFormats', 'type' => SettingType::Integer->value],
    );

    if ($number === false) {
      return;
    }

    $this->connection->update(
      'settings',
      ['value' => $this->names((int) $number), 'type' => SettingType::String->value],
      ['"key"' => 'media.allowedFormats'],
    );
  }

  private function names(int $number): string {
    if ($number === -1) {
      return 'all';
    }

    $names = array_filter(
      self::FORMATS,
      static fn (int $position): bool => ($number & 1 << $position) !== 0,
      ARRAY_FILTER_USE_KEY,
    );

    return implode(',', $names);
  }

  private function movePreferences(): void {
    /** @var list<array{user_id: string, preferences: string}> $rows */
    $rows = $this->connection->fetchAllAssociative('SELECT user_id, preferences FROM user_preferences');

    foreach ($rows as $row) {
      /** @var array<string, string|bool|null> $stored */
      $stored = json_decode($row['preferences'], true, 512, JSON_THROW_ON_ERROR);
      $renamed = array_intersect_key($stored, self::PREFERENCES);

      if ($renamed === []) {
        continue;
      }

      $migrated = array_diff_key($stored, $renamed);

      foreach ($renamed as $old => $value) {
        $migrated += [self::PREFERENCES[$old] => $value];
      }

      $this->connection->update(
        'user_preferences',
        ['preferences' => json_encode($migrated, JSON_THROW_ON_ERROR)],
        ['user_id' => $row['user_id']],
      );
    }
  }
}
