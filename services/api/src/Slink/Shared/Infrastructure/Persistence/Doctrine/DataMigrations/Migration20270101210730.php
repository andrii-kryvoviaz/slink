<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations;

use Slink\Shared\Domain\FileSystem\Storage\RenamableInterface;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;
use Slink\Shared\Infrastructure\FileSystem\StorageProviderLocator;

final class Migration20270101210730 implements DataMigrationInterface {
  private const string IMAGES = 'slink/images';
  private const string MEDIA = 'slink/media';

  public function __construct(
    private readonly StorageProviderLocator $locator,
  ) {}

  public function up(): void {
    $this->rename(self::IMAGES, self::MEDIA);
  }

  public function down(): void {
    $this->rename(self::MEDIA, self::IMAGES);
  }

  public function getDescription(): string {
    return 'Rename the folder of the uploads from images to media on the active storage';
  }

  private function rename(string $from, string $to): void {
    $storage = $this->locator->active();

    if (!$storage instanceof RenamableInterface) {
      return;
    }

    $storage->rename($from, $to);
  }
}
