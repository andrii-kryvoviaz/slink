<?php

declare(strict_types=1);

namespace Tests\Integration\Storage;

use Slink\Shared\Infrastructure\FileSystem\Storage\AbstractStorage;
use Slink\Shared\Infrastructure\FileSystem\Storage\LocalStorage;
use Symfony\Component\Filesystem\Filesystem;

final class LocalStorageContractTest extends StorageContractTestCase {
  private static string $root = '';

  public static function setUpBeforeClass(): void {
    self::$root = sys_get_temp_dir() . '/slink-storage-contract-' . bin2hex(random_bytes(6));

    parent::setUpBeforeClass();
  }

  public static function tearDownAfterClass(): void {
    parent::tearDownAfterClass();

    new Filesystem()->remove(self::$root);
  }

  #[\Override]
  protected static function backendName(): string {
    return 'local';
  }

  #[\Override]
  protected static function probeBackend(): bool {
    return true;
  }

  #[\Override]
  protected static function createStorage(): AbstractStorage {
    return new LocalStorage(self::createConfigurationProvider(['storage.adapter.local.dir' => self::$root]));
  }

  #[\Override]
  protected static function openRangeLength(): int {
    return self::BEYOND_LIMIT;
  }

  #[\Override]
  protected static function imageRoot(): string {
    return self::$root . '/slink/images';
  }

  #[\Override]
  protected static function cacheRoot(): string {
    return self::$root . '/slink/cache';
  }

  #[\Override]
  protected static function present(string $path): bool {
    return is_file($path);
  }
}
